<?php

declare(strict_types=1);

namespace Modules\Payment\App\Services;

use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\FlashSale\App\Contracts\FlashSaleAllocationInterface;
use Modules\Invoice\App\Contracts\PaymentInitiatorInterface;
use Modules\Invoice\App\DTOs\PaymentInitiationResult;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Contracts\CarrierBookingHoldInterface;
use Modules\Order\App\Contracts\PhysicalHandoffReadInterface;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\Enums\OrderAddressTypeCode;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Enums\PaymentStatus as OrderPaymentStatus;
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Contracts\PaymentGatewayInterface;
use Modules\Payment\App\Contracts\CodCollectionEvidenceInterface;
use Modules\Payment\App\Contracts\PaymentServiceInterface;
use Modules\Payment\App\Enums\GatewayKind;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentIntentStatus;
use Modules\Payment\App\Enums\PaymentIntentStatusCode;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Events\ManualCaptureRejected;
use Modules\Payment\App\Events\PaymentFailed;
use Modules\Payment\App\Events\PaymentSucceeded;
use Modules\Payment\App\Exceptions\CurrencyMismatchException;
use Modules\Payment\App\Exceptions\InvoicePaymentUnavailable;
use Modules\Payment\App\Exceptions\PhysicalPaymentTermsFrozen;
use Modules\Payment\App\Gateways\PaymobGateway;
use Modules\Payment\App\Gateways\TestPaymobGateway;
use Modules\Payment\App\Jobs\ProcessPaymentWebhookJob;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentEvent;
use Modules\Payment\App\Models\PaymentGateway;
use Modules\Payment\App\Models\PaymentIntent;
use Modules\Payment\App\Models\PaymentIntentOrderAllocation;
use Modules\Payment\App\Repositories\PaymentEventRepository;
use Modules\Payment\App\Repositories\PaymentGatewayRepository;
use Modules\Payment\App\Repositories\PaymentIntentRepository;
use Modules\Payment\App\Repositories\PaymentRepository;
use Modules\Refund\App\Contracts\RefundServiceInterface;
use Modules\Settings\App\Contracts\PlatformSettingServiceInterface;

class PaymentService extends BaseService implements PaymentInitiatorInterface, PaymentServiceInterface
{
    public function __construct(
        protected readonly PaymentRepository $paymentRepository,
        protected readonly PaymentGatewayRepository $gatewayRepository,
        protected readonly PaymentIntentRepository $intentRepository,
        protected readonly PaymentEventRepository $eventRepository,
        protected readonly Container $container,
        protected readonly PlatformSettingServiceInterface $platformSettings,
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->paymentRepository;
    }

    // ------------------------------------------------------------------
    // PaymentServiceInterface
    // ------------------------------------------------------------------

    public function initiate(Invoice $invoice, ?string $provider = null): PaymentInitiationResult
    {
        // An invoice that already reached a settled/reversed payment state
        // must never accept a new payment attempt — repeat clicks, retried
        // clients, or a stale UI must not re-charge or re-collect (BUG-005).
        if (in_array($invoice->status, [
            InvoiceStatus::PAID,
            InvoiceStatus::CREDITED,
            InvoiceStatus::PARTIALLY_CREDITED,
        ], true)) {
            throw new \InvalidArgumentException('This invoice has already been settled and cannot accept a new payment attempt.');
        }

        // A cancelled invoice (every child order cancelled / explicit
        // cancel) is dead — collecting against it would charge the buyer
        // for goods nobody will ship.
        if ($invoice->status === InvoiceStatus::CANCELLED) {
            throw new \InvalidArgumentException('This invoice has been cancelled and cannot accept a payment attempt.');
        }

        // Defence in depth for the same condition when the invoice row
        // itself lags its orders (the cancellation listener is queued).
        if (! $invoice->orders()->where('status', '!=', OrderStatusCode::CANCELLED->value)->exists()) {
            throw new \InvalidArgumentException('This invoice has no open order left to pay for.');
        }

        $this->assertPhysicalTermsMutable($invoice);

        // Zero-total shortcut — settle immediately via system_credit.
        $externalPaymentDue = $this->invoiceExternalPaymentDue($invoice);
        if (bccomp($externalPaymentDue, '0.00', 2) === 0) {
            return $this->initiateZeroTotalForInvoice($invoice);
        }

        // Serialize concurrent initiation for the same invoice — a double
        // click or retried client must not both reach the "no open attempt
        // yet" check and each create their own provider-side intent
        // (BUG-005). The lease covers the provider calls for this invoice only;
        // a caller that can't acquire it within the wait window fails fast
        // rather than silently duplicating the attempt.
        return Cache::lock("payment:initiate:invoice:{$invoice->id}", 120)
            ->block(5, fn () => $this->initiateLocked($invoice, $provider, $externalPaymentDue));
    }

    private function assertPhysicalTermsMutable(Invoice $invoice): void
    {
        if ($this->physicalTermsFrozen($invoice)) {
            throw new PhysicalPaymentTermsFrozen;
        }
    }

    private function physicalTermsFrozen(Invoice $invoice): bool
    {
        // The Shipping-bound Order read port serializes against retained parcel producers.
        // When called in the publication transaction, these locks last through local writes.
        $partial = $this->container->make(PhysicalHandoffReadInterface::class)
            ->hasForInvoice((int) $invoice->tenant_id, (int) $invoice->id);
        if ($partial || $this->paymentRepository->invoiceHasPhysicalRelease((int) $invoice->tenant_id, (int) $invoice->id)) {
            return true;
        }
        if ($this->container->bound(CarrierBookingHoldInterface::class)) {
            $holds = $this->container->make(CarrierBookingHoldInterface::class);
            foreach ($this->liveInvoiceOrderIds($invoice) as $orderId) {
                if ($holds->forOrder((int) $invoice->tenant_id, $orderId)) {
                    return true;
                }
            }
        }

        return false;
    }

    protected function initiateLocked(Invoice $invoice, ?string $provider, string $externalPaymentDue): PaymentInitiationResult
    {
        $this->assertPhysicalTermsMutable($invoice);
        // Already captured: invoices.status flips to PAID only through the
        // queued MarkInvoicePaidOnPaymentSucceeded listener, so between a
        // capture and that job (or if the job is delayed) the invoice row
        // still reads ISSUED. The payment ledger is authoritative here — a
        // captured/refunded payment on this invoice means "never charge
        // again", regardless of what the invoice row says.
        if (Payment::where('invoice_id', $invoice->id)
            ->whereIn('status', [
                PaymentStatusCode::PAID->value,
                PaymentStatusCode::PARTIAL_REFUND->value,
                PaymentStatusCode::REFUNDED->value,
            ])
            ->exists()
        ) {
            throw new \InvalidArgumentException('This invoice has already been paid and cannot accept a new payment attempt.');
        }

        // A prior attempt is still open (customer hasn't completed/abandoned
        // it yet, or a webhook hasn't landed) — surface it instead of
        // spawning a second provider-side intent.
        if (Payment::where('invoice_id', $invoice->id)
            ->whereIn('status', [
                PaymentStatusCode::PENDING->value,
                PaymentStatusCode::AWAITING_CONFIRMATION->value,
                PaymentStatusCode::PENDING_APPROVAL->value,
            ])
            ->exists()
        ) {
            throw new \InvalidArgumentException('A payment attempt for this invoice is already in progress.');
        }

        $tenantId = (int) $invoice->tenant_id;
        $gateways = $this->getActiveMethods($tenantId);

        if ($gateways->isEmpty()) {
            throw new \InvalidArgumentException('No payment method is currently available for this tenant.');
        }

        // The customer's chosen method wins; falling back to the lowest
        // sort_order only when no choice was expressed. An unknown or
        // inactive choice is an error, never a silent fallback to a
        // different payment method than the one the customer picked.
        $applePay = $provider === 'paymob_apple_pay';
        if ($applePay) {
            $provider = PaymentGatewayProvider::PAYMOB->value;
        }
        if ($provider !== null) {
            $gateway = $gateways->firstWhere('provider.value', $provider);

            if (! $gateway) {
                throw new \InvalidArgumentException(
                    "Payment method [{$provider}] is not available for this tenant."
                );
            }
        } else {
            $gateway = $gateways->first();
        }

        if ($applePay && ! in_array('Apple Pay', $gateway->getAttribute('hosted_methods') ?? [], true)) {
            throw new \InvalidArgumentException(__('payment::app.apple-pay-unavailable'));
        }
        $driver = $this->resolveDriver($gateway->provider);
        $capabilities = $driver->capabilities();

        // Validate the invoice's currency is accepted by the gateway before
        // any provider call. An empty whitelist means "accepts any currency".
        $supported = $driver->supportedCurrencies();
        if ($supported !== []) {
            $currencyCode = $this->resolveInvoiceCurrencyCode($invoice);
            if (! in_array($currencyCode, $supported, true)) {
                throw CurrencyMismatchException::forGateway(
                    $currencyCode,
                    $gateway->provider->value,
                    $supported,
                );
            }
        }

        // Publish the local attempt under the invoice lock so cancellation
        // can tell whether a provider may still collect the reserved amount.
        $intent = DB::transaction(function () use ($invoice, $tenantId, $gateway, $externalPaymentDue, $applePay): PaymentIntent {
            $this->lockPayableInvoice($invoice, $externalPaymentDue);
            $this->assertPhysicalTermsMutable($invoice);
            $this->assertFlashPaymentWindow($invoice);
            $this->assertNoUnresolvedHostedAttempt($invoice);

            return $this->createAllocatedIntent($invoice, $gateway->provider, $externalPaymentDue, $applePay);
        });

        // Branch on capabilities()->kind — never provider-name strings.
        // The single `$externalPaymentDue` computed by initiate() flows all
        // the way down — intent, gateway payload and payment row must agree
        // on one amount. Locked checks reject stale amounts before publication.
        if ($capabilities->kind === GatewayKind::ONLINE) {
            return $this->initiateOnline($invoice, $gateway, $driver, $intent, $externalPaymentDue, $applePay);
        }

        // Manual gateway (COD / Bank Transfer)
        return $this->initiateManual($invoice, $gateway, $driver, $intent, $externalPaymentDue);
    }

    public function getActiveMethods(int $tenantId): Collection
    {
        $gateways = $this->gatewayRepository->getActive($tenantId);
        $gateways->each(function (PaymentGateway $gateway): void {
            $isPaymob = $gateway->provider === PaymentGatewayProvider::PAYMOB;
            $isTest = $isPaymob && TestPaymobGateway::enabled();
            $gateway->setAttribute('is_test_adapter', $isTest);
            $gateway->setAttribute('hosted_methods', $isPaymob && ! $isTest
                ? array_values(PaymobGateway::hostedMethods($gateway->decryptConfig() ?? []))
                : []);
        });
        $allowlist = PaymentGatewayProvider::parseAllowlist(
            $this->platformSettings->get('payment_providers_enabled'),
        );

        if ($allowlist === []) {
            return $gateways;
        }

        return $gateways->filter(
            static fn (PaymentGateway $gateway): bool => in_array($gateway->provider->value, $allowlist, true),
        )->values();
    }

    public function initiateForCustomerOrder(int $orderId, int $tenantId, int $userId, ?string $provider = null): PaymentInitiationResult
    {
        $order = Order::where('id', $orderId)
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->firstOrFail();

        // 079-multi-vendor-checkout: payment is initiated at the invoice
        // level — retrying "this order's" payment retries the whole
        // umbrella invoice, since that's the actual unit of payment now.
        $invoice = $order->invoice()->firstOrFail();

        return $this->initiate($invoice, $provider);
    }

    public function customerInvoicePaymentAction(int $invoiceId, int $tenantId, int $userId): array
    {
        return $this->paymentAction($this->customerInvoice($invoiceId, $tenantId, $userId));
    }

    public function resumeCustomerInvoicePayment(int $invoiceId, int $tenantId, int $userId, ?string $provider = null): array
    {
        $invoice = $this->customerInvoice($invoiceId, $tenantId, $userId);
        $action = $this->paymentAction($invoice);
        if ($action['state'] !== 'ready') {
            return $action;
        }

        try {
            $this->initiate($invoice, $provider ?? $action['provider']);
        } catch (\Throwable $error) {
            // A parallel resume can have published an open attempt already.
            $action = $this->paymentAction($invoice->refresh());
            if ($action['state'] === 'ready') {
                throw $error;
            }

            return $action;
        }

        return $this->paymentAction($invoice->refresh());
    }

    private function customerInvoice(int $invoiceId, int $tenantId, int $userId): Invoice
    {
        return Invoice::query()->where('tenant_id', $tenantId)->where('user_id', $userId)->findOrFail($invoiceId);
    }

    private function paymentAction(Invoice $invoice): array
    {
        $payments = $invoice->payments()->where('tenant_id', $invoice->tenant_id);
        $payment = (clone $payments)->whereIn('status', [
            PaymentStatusCode::PAID->value, PaymentStatusCode::PARTIAL_REFUND->value, PaymentStatusCode::REFUNDED->value,
        ])->latest('id')->first() ?? $payments->latest('id')->first();
        $intent = PaymentIntent::query()->where('tenant_id', $invoice->tenant_id)
            ->where('invoice_id', $invoice->id)->latest('id')->first();
        $redirect = $payment?->metadata['redirect_url'] ?? null;
        $isTest = ($payment?->metadata['is_test'] ?? false) === true;
        $closed = $invoice->status === InvoiceStatus::CANCELLED
            || ! $invoice->orders()->where('tenant_id', $invoice->tenant_id)
                ->where('status', '!=', OrderStatusCode::CANCELLED->value)->exists();
        $state = match (true) {
            $closed => 'closed',
            in_array($payment?->status, [PaymentStatus::PAID, PaymentStatus::PARTIAL_REFUND, PaymentStatus::REFUNDED], true)
                || ! in_array($invoice->status->value, InvoiceStatus::payableValues(), true) => 'paid',
            $this->hasCheckoutClosingFailure($invoice) => 'closed',
            in_array($payment?->status, [PaymentStatus::AWAITING_CONFIRMATION, PaymentStatus::PENDING_APPROVAL], true) => 'awaiting_confirmation',
            $payment?->status === PaymentStatus::PENDING && ($redirect || $isTest)
                && $intent?->status !== PaymentIntentStatus::PROCESSING => 'requires_action',
            $payment?->status === PaymentStatus::PENDING || $this->unresolvedHostedAttemptExists($invoice) => 'reconciling',
            $this->physicalTermsFrozen($invoice) => 'closed',
            default => 'ready',
        };

        return [
            'state' => $state,
            'provider' => $intent?->metadata['requested_provider'] ?? $payment?->provider->value ?? $intent?->provider,
            'redirect_url' => $state === 'requires_action' ? $redirect : null,
            'proof_required' => $state === 'awaiting_confirmation' && $payment?->provider === PaymentGatewayProvider::BANK_TRANSFER
                && $payment->status === PaymentStatus::AWAITING_CONFIRMATION,
            'proof_expires_at' => $payment?->metadata['proof_expires_at'] ?? null,
            'is_test' => $isTest,
            'test_actions_available' => $isTest && TestPaymobGateway::enabled() && $state === 'requires_action',
            'payment_id' => $payment?->id,
        ];
    }

    private function unresolvedHostedAttemptExists(Invoice $invoice): bool
    {
        return PaymentIntent::query()->where('tenant_id', $invoice->tenant_id)->where('invoice_id', $invoice->id)
            ->where('provider', PaymentGatewayProvider::PAYMOB->value)->whereIn('status', [
                PaymentIntentStatusCode::PENDING->value, PaymentIntentStatusCode::REQUIRES_ACTION->value,
                PaymentIntentStatusCode::PROCESSING->value,
            ])->exists();
    }

    private function hasCheckoutClosingFailure(Invoice $invoice): bool
    {
        return $invoice->payments()->where('tenant_id', $invoice->tenant_id)
            ->where('status', PaymentStatusCode::FAILED->value)
            ->where('metadata->checkout_closed_by_provider', true)->exists();
    }

    private function assertNoUnresolvedHostedAttempt(Invoice $invoice): void
    {
        if ($this->unresolvedHostedAttemptExists($invoice)) {
            throw new InvoicePaymentUnavailable(__('payment::app.payment-attempt-unresolved'));
        }
    }

    private function createAllocatedIntent(
        Invoice $invoice,
        PaymentGatewayProvider $provider,
        string $externalDue,
        bool $applePay = false,
    ): PaymentIntent {
        $intent = $this->intentRepository->create([
            'tenant_id' => $invoice->tenant_id,
            'invoice_id' => $invoice->id,
            'provider' => $provider,
            'amount' => $externalDue,
            'currency_id' => $invoice->currency_id,
            'status' => $provider === PaymentGatewayProvider::SYSTEM_CREDIT ? PaymentIntentStatus::SUCCEEDED : PaymentIntentStatus::PENDING,
            'metadata' => [
                'merchant_attempt_reference' => (string) Str::uuid(),
                'requested_provider' => $applePay ? 'paymob_apple_pay' : $provider->value,
            ],
        ]);
        $allocations = [];
        $allocatedTotal = '0.00';
        foreach ($invoice->orders()->where('tenant_id', $invoice->tenant_id)
            ->where('status', '!=', OrderStatusCode::CANCELLED->value)->orderBy('id')->get() as $order) {
            if ((int) $order->currency_id !== (int) $invoice->currency_id) {
                throw new InvoicePaymentUnavailable(__('payment::app.payment-terms-frozen'));
            }

            $externalAmount = $this->externalPaymentDue($order);
            $allocatedTotal = bcadd($allocatedTotal, $externalAmount, 2);
            $allocations[] = [
                'tenant_id' => $invoice->tenant_id,
                'order_id' => $order->id,
                'currency_id' => $invoice->currency_id,
                'external_amount' => $externalAmount,
                'wallet_amount' => $order->wallet_total ?? '0.00',
                'gift_card_amount' => $order->gift_card_total ?? '0.00',
            ];
        }
        if (bccomp($allocatedTotal, $externalDue, 2) !== 0) {
            throw new InvoicePaymentUnavailable(__('payment::app.payment-terms-frozen'));
        }
        $intent->orderAllocations()->createMany($allocations);

        return $intent;
    }

    public function handleWebhook(string $provider, Request $request): bool
    {
        $providerEnum = PaymentGatewayProvider::tryFrom($provider);

        if (! $providerEnum) {
            Log::warning('Payment webhook for unknown provider.', ['provider' => $provider]);

            return false;
        }

        $rawBody = $request->getContent() ?: '';
        $payload = $request->json()->all();
        // Card tokens are retrieved directly from Paymob for returning customers.
        // A token notification is never a financial transaction or an audit payload.
        if ($providerEnum === PaymentGatewayProvider::PAYMOB && ($payload['type'] ?? null) === 'TOKEN') {
            return true;
        }
        $driver = $this->resolveDriver($providerEnum);

        // Normalize first. This is a pure transformation of the payload — it
        // writes nothing — and it is the only way to learn WHICH payment the
        // event refers to, which in turn tells us which tenant's credentials
        // the signature must be checked against. Gateway accounts are per
        // tenant, so there is no single secret we could verify against first.
        $normalized = $driver->handleWebhook($payload);

        if (empty($normalized['event_type']) || empty($normalized['provider_event_id'])) {
            Log::warning('Payment webhook returned empty normalized data.', [
                'provider' => $provider,
            ]);

            return false;
        }

        // Resolve the payment from the provider-side reference BEFORE any
        // idempotency lookup. This establishes the trust boundary (tenant)
        // first, so an untrusted/unmatched payload can never claim the
        // dedupe identity a later verified event needs (SEC-001).
        $payment = $this->resolvePaymentFromWebhook($provider, $normalized);
        if (! $payment && ! $this->isRefundWebhookEvent($normalized, $normalized['status'])) {
            $payment = $this->recoverKnownIntentPayment($providerEnum, $driver, $request, $rawBody, $normalized);
        }

        if (! $payment) {
            Log::warning('Payment webhook: no matching payment/intent found.', [
                'provider' => $provider,
                'provider_event_id' => $normalized['provider_event_id'],
            ]);

            // Quarantine under a namespace that is structurally disjoint from
            // the authoritative dedupe key below ("orphan:" prefix). An
            // attacker who predicts/replays an event ID can therefore only
            // ever collide with other orphans, never suppress the real,
            // signed event that later matches a payment. The signature is
            // deliberately NOT verified here: with no matched payment there
            // is no tenant, and therefore no secret to verify against. The
            // row is inert — it carries no tenant and drives no transition.
            $orphanKey = "orphan:{$provider}:{$normalized['provider_event_id']}";

            $this->createEventIdempotently([
                'tenant_id' => null,
                'provider' => $provider,
                'event_type' => $normalized['event_type'],
                'provider_event_id' => $normalized['provider_event_id'],
                'payload' => [],
                'processed' => false,
                'idempotency_key' => $orphanKey,
            ]);

            return true;
        }

        // Now that the tenant is known, verify the signature against THAT
        // tenant's credentials. Everything below this line is state-changing.
        // Deliberately NOT scoped to is_active — a tenant disabling the
        // gateway for new checkouts must not invalidate verification for a
        // payment that was already initiated against it (BUG-008).
        $gateway = $this->gatewayRepository->findByProvider(
            (int) $payment->tenant_id,
            $providerEnum,
        );

        if (! $gateway || ! $driver->verifyWebhookSignature($gateway, $request, $rawBody)) {
            Log::warning('Payment webhook signature verification failed.', [
                'provider' => $provider,
                'payment_id' => $payment->id,
                'tenant_id' => $payment->tenant_id,
                'gateway_configured' => (bool) $gateway,
            ]);

            return false;
        }

        // Authoritative idempotency key is scoped to the verified tenant, so
        // two tenants' merchant accounts can never collide even if a
        // provider ever reused an event ID across accounts.
        $idempotencyKey = "{$payment->tenant_id}:{$provider}:{$normalized['provider_event_id']}";
        if (in_array($normalized['status'], ['unknown', 'failed', 'cancelled'], true)) {
            // A provider can update the same transaction from pending or
            // failed to captured. Retain both observations independently.
            $idempotencyKey .= ':'.$normalized['status'];
        }

        if ($this->eventRepository->findByIdempotencyKey($idempotencyKey)) {
            Log::info('Payment webhook already processed (idempotent).', [
                'idempotency_key' => $idempotencyKey,
            ]);

            // A replay is a successful no-op, not a rejection — returning an
            // error would make the provider retry a already-handled event.
            return true;
        }

        // Record the event (before processing — on failure it stays processed=false).
        $event = $this->createEventIdempotently([
            'tenant_id' => (int) $payment->tenant_id,
            'provider' => $provider,
            'event_type' => $normalized['event_type'],
            'provider_event_id' => $normalized['provider_event_id'],
            'payload' => $payload,
            'processed' => false,
            'idempotency_key' => $idempotencyKey,
        ]);

        if (! $event) {
            // Lost the create race to a concurrent identical request — the
            // other request's dispatch already owns this event.
            return true;
        }

        // Dispatch the async state transition on the critical queue.
        // The controller acks immediately; the job marks the event processed
        // on success and fires PaymentSucceeded/Failed domain events.
        ProcessPaymentWebhookJob::dispatch($event->id, $payment->id, $normalized, (int) $payment->tenant_id);

        return true;
    }

    /**
     * Recover publication after an acknowledged remote intent. A callback
     * with no retained provider reference remains inert for operator review.
     */
    private function recoverKnownIntentPayment(
        PaymentGatewayProvider $provider,
        PaymentGatewayInterface $driver,
        Request $request,
        string $rawBody,
        array $normalized,
    ): ?Payment {
        $reference = $normalized['provider_intent_id'] ?? null;
        if (! is_string($reference) || $reference === ''
            || ! in_array($normalized['status'], ['succeeded', 'failed', 'cancelled'], true)) {
            return null;
        }
        $matches = PaymentIntent::query()->where('provider', $provider->value)->where('provider_intent_id', $reference)
            ->where('status', PaymentIntentStatusCode::PROCESSING->value)->limit(2)->get();
        $intent = $matches->count() === 1 ? $matches->first() : null;
        if ($intent === null || $intent->invoice_id === null || ($intent->metadata['requires_reconciliation'] ?? false) !== true
            || ($intent->metadata['is_test'] ?? false) === true) {
            return null;
        }
        $gateway = $this->gatewayRepository->findByProvider((int) $intent->tenant_id, $provider);
        if ($gateway === null || ! $driver->verifyWebhookSignature($gateway, $request, $rawBody)) {
            return null;
        }

        return DB::transaction(function () use ($intent, $provider, $normalized): ?Payment {
            DB::table('tenants')->where('id', $intent->tenant_id)->lockForUpdate()->first();
            $intent = PaymentIntent::query()->where('tenant_id', $intent->tenant_id)->lockForUpdate()->findOrFail($intent->id);
            $payment = Payment::query()->where('tenant_id', $intent->tenant_id)->where('payment_intent_id', $intent->id)->first();
            if ($payment !== null) {
                return $payment;
            }

            $candidate = new Payment(['tenant_id' => $intent->tenant_id, 'currency_id' => $intent->currency_id]);
            if ($intent->status !== PaymentIntentStatus::PROCESSING
                || ! $intent->orderAllocations()->where('tenant_id', $intent->tenant_id)->exists()
                || ! $this->matchesObservedAmount($candidate, (string) $intent->amount, $normalized)) {
                return null;
            }

            return Payment::query()->create([
                'tenant_id' => $intent->tenant_id,
                'invoice_id' => $intent->invoice_id,
                'payment_intent_id' => $intent->id,
                'provider' => $provider,
                'amount' => $intent->amount,
                'currency_id' => $intent->currency_id,
                'status' => PaymentStatus::PENDING,
                'metadata' => ['has_order_allocations' => true, 'recovered_publication' => true],
            ]);
        }, 3);
    }

    /**
     * Create a PaymentEvent row, tolerating a concurrent duplicate insert on
     * the unique idempotency_key. Two racing requests for the same event
     * must produce exactly one row and one dispatch, not a 500.
     */
    protected function createEventIdempotently(array $data): ?PaymentEvent
    {
        try {
            return $this->eventRepository->create($data);
        } catch (QueryException $e) {
            if ($this->isUniqueConstraintViolation($e)) {
                return null;
            }

            throw $e;
        }
    }

    protected function isUniqueConstraintViolation(QueryException $e): bool
    {
        return in_array((string) $e->getCode(), ['23000', '23505'], true);
    }

    /**
     * Locate the Payment a normalized webhook event refers to, by provider
     * transaction reference first and payment intent reference second.
     */
    public function resolvePaymentFromNormalizedWebhook(string $provider, array $normalized): ?Payment
    {
        return $this->resolvePaymentFromWebhook($provider, $normalized);
    }

    protected function resolvePaymentFromWebhook(string $provider, array $normalized): ?Payment
    {
        if (! empty($normalized['provider_transaction_id'])) {
            $payment = $this->paymentRepository->findByProviderTransactionId(
                $provider,
                $normalized['provider_transaction_id'],
            );

            if ($payment) {
                return $payment;
            }
        }

        if (! empty($normalized['provider_intent_id'])) {
            $intent = $this->intentRepository->findByProviderIntentId(
                $provider,
                $normalized['provider_intent_id'],
            );

            if ($intent) {
                return Payment::where('payment_intent_id', $intent->id)->first();
            }
        }

        return null;
    }

    public function uploadProof(int $paymentId, int $userId, UploadedFile $file): Payment
    {
        $payment = $this->paymentRepository->findByIdForUser($paymentId, $userId);

        if ($payment->provider !== PaymentGatewayProvider::BANK_TRANSFER) {
            throw new \InvalidArgumentException('Proof upload is only allowed for bank transfer payments.');
        }

        if ($payment->status !== PaymentStatus::AWAITING_CONFIRMATION) {
            throw new \InvalidArgumentException('Proof upload is only allowed for payments awaiting confirmation.');
        }

        $disk = config('payment.proof_disk');
        $previousPath = null;
        $path = $file->store('payment-proofs', $disk);

        try {
            $previousPath = DB::transaction(function () use ($payment, $paymentId, $path): ?string {
                DB::table('tenants')->where('id', $payment->tenant_id)->lockForUpdate()->first();
                $locked = $this->paymentRepository->findByIdGlobalForUpdate($paymentId);
                if ($locked->status !== PaymentStatus::AWAITING_CONFIRMATION) {
                    throw new \InvalidArgumentException('Proof upload is only allowed for payments awaiting confirmation.');
                }
                if ($locked->invoice !== null) {
                    $this->lockPayableInvoice($locked->invoice, (string) $locked->amount);
                    $this->assertFlashPaymentWindow($locked->invoice);
                }

                $previousPath = $locked->proof_path;
                $this->paymentRepository->update(['proof_path' => $path, 'status' => PaymentStatus::PENDING_APPROVAL], $paymentId);

                return $previousPath;
            });
        } catch (\Throwable $e) {
            // The DB write failed after the object landed on disk — remove
            // the now-unreferenced upload rather than leaving it orphaned
            // (BUG-014).
            Storage::disk($disk)->delete($path);

            throw $e;
        }

        // A re-upload replaces the previous evidence; the old object is no
        // longer referenced by any Payment row, so it must not linger.
        if ($previousPath && $previousPath !== $path) {
            Storage::disk($disk)->delete($previousPath);
        }

        return $payment->fresh();
    }

    public function getProofFileForTenant(int $paymentId, int $tenantId): array
    {
        $payment = $this->paymentRepository->findById($paymentId, $tenantId);

        if (empty($payment->proof_path)) {
            abort(404, __('payment::app.payment-proof.unavailable'));
        }

        return [
            'disk' => config('payment.proof_disk'),
            'path' => $payment->proof_path,
        ];
    }

    public function approveManualCapture(int $paymentId, string $actorType, int $actorId): Payment
    {
        return DB::transaction(function () use ($paymentId, $actorType, $actorId): Payment {
            $scope = Payment::query()->findOrFail($paymentId, ['tenant_id']);
            DB::table('tenants')->where('id', $scope->tenant_id)->lockForUpdate()->first();
            // Locked for the duration of the transaction so a concurrent
            // approve/reject cannot read the same stale status (BUG-006).
            $payment = $this->paymentRepository->findByIdGlobalForUpdate($paymentId);

            // Reject online gateways — manual capture only applies to manual gateways.
            $driver = $this->resolveDriver($payment->provider);
            if ($driver->capabilities()->kind === GatewayKind::ONLINE) {
                throw new \InvalidArgumentException('Manual capture is not supported for online gateway payments.');
            }

            // Idempotent no-op: if already paid, return as-is.
            if ($payment->status === PaymentStatus::PAID) {
                return $payment;
            }

            if (! in_array($payment->status, [
                PaymentStatus::AWAITING_CONFIRMATION,
                PaymentStatus::PENDING_APPROVAL,
            ], true)) {
                throw new \InvalidArgumentException('Payment is not in a manually-capturable state.');
            }

            // A provider that requires proof (bank transfer) may only be
            // approved once proof has been uploaded — that transition moves
            // the payment to PENDING_APPROVAL. AWAITING_CONFIRMATION is a
            // legal approval state only for gateways that never require
            // proof (COD) (BUG-007).
            $capabilities = $driver->capabilities();
            if ($capabilities->requiresProof
                && ($payment->status !== PaymentStatus::PENDING_APPROVAL || empty($payment->proof_path))
            ) {
                throw new \InvalidArgumentException('This payment requires verified proof before it can be approved.');
            }
            if ($payment->invoice !== null) {
                $this->lockPayableInvoice($payment->invoice, (string) $payment->amount);
            }
            if ($payment->provider === PaymentGatewayProvider::COD && $this->container->bound(CodCollectionEvidenceInterface::class)) {
                $orderAmounts = [];
                $allocations = $payment->frozenOrderAllocations();
                if ($allocations !== null) {
                    foreach ($allocations as $allocation) {
                        $orderAmounts[(int) $allocation->order_id] = $allocation->external_amount;
                    }
                } else {
                    foreach ($payment->affectedOrders() as $order) {
                        if ($order->status->value !== 'cancelled') {
                            $orderAmounts[(int) $order->id] = $this->externalPaymentDue($order);
                        }
                    }
                }
                $this->container->make(CodCollectionEvidenceInterface::class)
                    ->assertForCodCapture((int) $payment->tenant_id, (int) $payment->currency_id, $orderAmounts);
            }

            $this->paymentRepository->update([
                'status' => PaymentStatus::PAID,
                'paid_at' => now(),
                'confirmed_by_id' => $actorId,
                'confirmed_by_type' => $actorType,
            ], $paymentId);

            // Mirror onto every order this payment settles (one for a
            // legacy payment, N for an invoice-level one).
            $this->mirrorOrderPaymentStatus($payment, OrderPaymentStatus::PAID, ['paid_at' => now()]);

            $paid = $payment->fresh();

            // Fire domain event through the same path as an online capture so
            // downstream listeners (order confirmation, inventory capture)
            // run only once the transaction is durable.
            DB::afterCommit(fn () => PaymentSucceeded::dispatch($paid));

            return $paid;
        });
    }

    public function rejectManualCapture(int $paymentId, string $reason, string $actorType, int $actorId): Payment
    {
        return DB::transaction(function () use ($paymentId, $reason, $actorType, $actorId): Payment {
            $payment = $this->paymentRepository->findByIdGlobalForUpdate($paymentId);

            // Reject online gateways — manual rejection only applies to manual gateways.
            $driver = $this->resolveDriver($payment->provider);
            if ($driver->capabilities()->kind === GatewayKind::ONLINE) {
                throw new \InvalidArgumentException('Manual rejection is not supported for online gateway payments.');
            }

            if (! in_array($payment->status, [
                PaymentStatus::AWAITING_CONFIRMATION,
                PaymentStatus::PENDING_APPROVAL,
            ], true)) {
                throw new \InvalidArgumentException('Payment is not in a manually-rejectable state.');
            }

            // Return to awaiting_confirmation, clear proof and confirmed_by.
            // The reason is merged into the metadata array rather than written
            // through a `metadata->key` path — that JSON-path syntax only works
            // on the query builder, and would be dropped by Eloquent's fill().
            $this->paymentRepository->update([
                'status' => PaymentStatus::AWAITING_CONFIRMATION,
                'proof_path' => null,
                'confirmed_by_id' => null,
                'confirmed_by_type' => null,
                'metadata' => array_merge($payment->metadata ?? [], [
                    'rejection_reason' => $reason,
                    'rejected_by_type' => $actorType,
                    'rejected_by_id' => $actorId,
                    'rejected_at' => now()->toIso8601String(),
                ]),
            ], $paymentId);

            // Revert every affected order's payment status to
            // awaiting_confirmation.
            $this->mirrorOrderPaymentStatus($payment, OrderPaymentStatus::AWAITING_CONFIRMATION);

            // Eager-load `order` + `invoice` before the afterCommit dispatch:
            // the queued NotifyBuyerOfManualCaptureRejection listener uses
            // SerializesModels, which only restores relations that were
            // loaded at serialization time. It resolves the buyer through
            // whichever of the two this payment targets.
            $rejected = $payment->fresh(['order', 'invoice']);

            // The rejected object is no longer referenced by the Payment row
            // (proof_path was just cleared) — delete it once the transaction
            // is durable so a rolled-back rejection can't lose evidence
            // still needed elsewhere (BUG-014).
            $previousPath = $payment->getRawOriginal('proof_path');
            if ($previousPath) {
                $disk = config('payment.proof_disk');
                DB::afterCommit(fn () => Storage::disk($disk)->delete($previousPath));
            }

            DB::afterCommit(fn () => ManualCaptureRejected::dispatch($rejected, $reason));

            return $rejected;
        });
    }

    public function ensureZeroTotalSettlement(Order $order): void
    {
        if (bccomp($this->externalPaymentDue($order), '0.00', 2) !== 0) {
            return;
        }

        DB::transaction(function () use ($order): void {
            DB::table('tenants')->where('id', $order->tenant_id)->lockForUpdate()->first();
            // Lock the Order row so concurrent callers for the same order are
            // serialized — the second transaction blocks here until the
            // first commits, at which point its own existence check below
            // observes the already-created settlement (DATA-001).
            Order::where('tenant_id', $order->tenant_id)->whereKey($order->id)->lockForUpdate()->firstOrFail();

            $existing = Payment::where('order_id', $order->id)
                ->where('provider', PaymentGatewayProvider::SYSTEM_CREDIT)
                ->first();

            if ($existing) {
                return;
            }

            $payment = $this->paymentRepository->create([
                'tenant_id' => (int) $order->tenant_id,
                'order_id' => $order->id,
                'provider' => PaymentGatewayProvider::SYSTEM_CREDIT,
                'amount' => '0.00',
                'currency_id' => $order->currency_id,
                'status' => PaymentStatus::PAID,
                'paid_at' => now(),
                'metadata' => ['settled_by' => 'system_credit'],
            ]);

            // Update order payment status.
            $order->update([
                'payment_status' => OrderPaymentStatus::PAID,
                'paid_at' => now(),
            ]);

            DB::afterCommit(fn () => PaymentSucceeded::dispatch($payment->fresh()));
        });
    }

    public function listPayments(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->paymentRepository->list($tenantId, $filters, $perPage);
    }

    public function getPayment(int $paymentId, int $tenantId): Payment
    {
        return $this->paymentRepository->findById($paymentId, $tenantId);
    }

    public function listPaymentsGlobal(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->paymentRepository->listGlobal($filters, $perPage);
    }

    public function getPaymentGlobal(int $paymentId): Payment
    {
        return $this->paymentRepository->findByIdGlobal($paymentId);
    }

    public function listPaymentsForUser(int $tenantId, int $userId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->paymentRepository->listForUser($tenantId, $userId, $filters, $perPage);
    }

    public function getPaymentForUser(int $paymentId, int $userId): Payment
    {
        return $this->paymentRepository->findByIdForUser($paymentId, $userId);
    }

    /**
     * Process a recorded webhook event — called by ProcessPaymentWebhookJob.
     *
     * Performs the state transition on the Payment/Order/Intent, then marks
     * the event row as processed. Fire-and-forget domain events from the
     * transition methods (PaymentSucceeded/Failed) drive downstream listeners.
     */
    public function processWebhookEvent(int $eventId, int $paymentId, array $normalized): void
    {
        DB::transaction(function () use ($eventId, $paymentId, $normalized): void {
            // Lock the event row first so two concurrent workers processing
            // the same event (original dispatch racing a sweeper redispatch)
            // serialize here instead of both mutating Payment/Order (BUG-004).
            $event = $this->eventRepository->findByIdForUpdate($eventId);

            if (! $event || $event->processed) {
                // Already processed (or gone) — nothing left to do. This is
                // the guard that makes retries/redispatch safe.
                return;
            }

            // Lock the payment row for the same reason, and so a manual
            // capture racing this webhook cannot read a stale status either.
            DB::table('tenants')->where('id', $event->tenant_id)->lockForUpdate()->first();
            $payment = $this->paymentRepository->findByIdGlobalForUpdate($paymentId);
            if ((int) $event->tenant_id !== (int) $payment->tenant_id || $event->provider !== $payment->provider->value) {
                throw new \LogicException('Payment event does not belong to this payment scope.');
            }

            $review = $this->processWebhookStatus($payment, $normalized['status'], $normalized);
            $payload = $event->payload ?? [];
            if ($review !== null) {
                $event->update(['payload' => [...$payload,
                    '_cartjoin_reconciliation' => $review, '_cartjoin_payment_id' => (int) $payment->id]]);
            } elseif (isset($payload['_cartjoin_reconciliation'])) {
                unset($payload['_cartjoin_reconciliation'], $payload['_cartjoin_payment_id']);
                $event->update(['payload' => $payload]);
            }

            $this->eventRepository->markProcessed($eventId);
        });
    }

    // ------------------------------------------------------------------
    // Private helpers
    // ------------------------------------------------------------------

    /**
     * Resolve a gateway driver from the container by provider enum.
     */
    protected function resolveDriver(PaymentGatewayProvider $provider): PaymentGatewayInterface
    {
        return $this->container->make("payment-gateway.{$provider->value}");
    }

    /**
     * Mirror a payment-state change onto `orders.payment_status` for every
     * order the payment settles — the single order of a legacy payment or
     * all N child orders of an invoice-level payment
     * (079-multi-vendor-checkout). One query-builder UPDATE over the id
     * set; never touches `orders.status` (that state machine belongs to
     * OrderService via the PaymentSucceeded/PaymentFailed listeners).
     *
     * @param  array<string, mixed>  $extra  Additional columns (e.g. paid_at).
     */
    protected function mirrorOrderPaymentStatus(Payment $payment, OrderPaymentStatus $status, array $extra = []): void
    {
        $orderIds = $payment->affectedOrderIds();

        if ($orderIds === []) {
            return;
        }

        // A cancelled sibling order is dead — its payment flag must never be
        // rewritten by a later capture/failure of the umbrella payment.
        Order::query()
            ->whereIn('id', $orderIds)
            ->where('tenant_id', (int) $payment->tenant_id)
            ->where('status', '!=', OrderStatusCode::CANCELLED->value)
            ->whereNotIn('payment_status', [
                PaymentStatusCode::PAID->value, PaymentStatusCode::PARTIAL_REFUND->value, PaymentStatusCode::REFUNDED->value,
            ])
            ->update(['payment_status' => PaymentStatusCode::fromWire($status->value)->value] + $extra);
    }

    /**
     * Initiate payment through an online gateway (Paymob, Stripe, …).
     *
     * 079-multi-vendor-checkout: takes the umbrella Invoice — one payment
     * covers every one of the invoice's child orders. `order_id` is left
     * null on the created Payment row (see Payment model docblock);
     * `invoice_id` is the authoritative link.
     */
    protected function initiateOnline(
        Invoice $invoice,
        PaymentGateway $gateway,
        PaymentGatewayInterface $driver,
        PaymentIntent $intent,
        string $externalPaymentDue,
        bool $applePay = false,
    ): PaymentInitiationResult {
        // One eager load serves both address extractors and the buyer email.
        $invoice->loadMissing(['orders.addresses', 'user']);

        $payload = [
            'amount' => $externalPaymentDue,
            'currency' => $this->resolveInvoiceCurrencyCode($invoice),
            'order_reference' => $intent->metadata['merchant_attempt_reference'],
            'apple_pay' => $applePay,
            'shipping_data' => $this->extractInvoiceShippingData($invoice),
            'billing_data' => $this->extractInvoiceBillingData($invoice),
        ];

        $merchant = null;
        if (! $applePay && $driver instanceof PaymobGateway && ! ($driver instanceof TestPaymobGateway)
            && $invoice->user && ! $invoice->user->is_guest) {
            $config = $gateway->decryptConfig() ?? [];
            if (! empty($config['public_key']) && ! empty($config['secret_key'])) {
                $merchant = hash('sha256', $config['public_key']);
                $payload['previous_provider_order'] = $this->intentRepository->latestPaidHostedOrder(
                    (int) $invoice->tenant_id, (int) $invoice->user_id, $merchant
                );
            }
        }

        try {
            $result = $driver->createIntent($gateway, $payload);
        } catch (\Throwable $error) {
            $this->intentRepository->update([
                'status' => PaymentIntentStatus::PROCESSING,
                'metadata' => [...$intent->metadata, 'requires_reconciliation' => true],
            ], $intent->id);

            throw $error;
        }

        try {
            return DB::transaction(function () use ($invoice, $gateway, $intent, $result, $merchant, $externalPaymentDue): PaymentInitiationResult {
                $this->lockPayableInvoice($invoice, $externalPaymentDue);
                $this->assertPhysicalTermsMutable($invoice);
                // Update intent with the provider-side reference.
                $this->intentRepository->update([
                    'provider_intent_id' => $result['provider_intent_id'],
                    'metadata' => array_merge($intent->metadata ?? [], $merchant ? ['hosted_merchant' => $merchant] : []),
                    'client_secret_reference' => $result['client_secret_reference'],
                    'status' => PaymentIntentStatus::REQUIRES_ACTION,
                ], $intent->id);

                // Create a pending payment row.
                $payment = $this->paymentRepository->create([
                    'tenant_id' => (int) $invoice->tenant_id,
                    'invoice_id' => $invoice->id,
                    'payment_intent_id' => $intent->id,
                    'provider' => $gateway->provider,
                    'amount' => $externalPaymentDue,
                    'currency_id' => $invoice->currency_id,
                    'status' => PaymentStatus::PENDING,
                    'metadata' => [
                        'has_order_allocations' => true,
                        'is_test' => ($result['is_test'] ?? false) === true,
                        'redirect_url' => $result['redirect_url'],
                    ],
                ]);

                // Every child order mirrors the invoice's pending payment status.
                $this->mirrorOrderPaymentStatus($payment, OrderPaymentStatus::PENDING);

                return new PaymentInitiationResult(
                    status: 'requires_action',
                    redirectUrl: $result['redirect_url'],
                    gatewayReference: $result['client_secret_reference'],
                    isTest: ($result['is_test'] ?? false) === true,
                    paymentId: (int) $payment->id,
                );
            }, 3);
        } catch (\Throwable $error) {
            // An online intent may exist remotely, but no redirect/payment row is
            // published. Preserve its reference for reconciliation, never pretend
            // the provider cancelled it or that a payment was collected.
            $intent->refresh();
            if ($intent->status === PaymentIntentStatus::PENDING) {
                $this->intentRepository->update([
                    'provider_intent_id' => $result['provider_intent_id'],
                    'client_secret_reference' => $result['client_secret_reference'],
                    'status' => PaymentIntentStatus::PROCESSING,
                    'metadata' => [...$intent->metadata, 'requires_reconciliation' => true, 'is_test' => ($result['is_test'] ?? false) === true],
                ], $intent->id);
            }
            throw $error;
        }

    }

    /**
     * Initiate payment through a manual gateway (COD / Bank Transfer).
     */
    protected function initiateManual(
        Invoice $invoice,
        PaymentGateway $gateway,
        PaymentGatewayInterface $driver,
        PaymentIntent $intent,
        string $externalPaymentDue,
    ): PaymentInitiationResult {
        try {
            return DB::transaction(function () use ($invoice, $gateway, $driver, $intent, $externalPaymentDue): PaymentInitiationResult {
                $this->lockPayableInvoice($invoice, $externalPaymentDue);
                $this->assertFlashPaymentWindow($invoice);
                $this->assertPhysicalTermsMutable($invoice);
                $capabilities = $driver->capabilities();

                // COD awaits collection, and bank transfer awaits proof.
                $paymentStatus = PaymentStatus::AWAITING_CONFIRMATION;
                $orderPaymentStatus = OrderPaymentStatus::AWAITING_CONFIRMATION;
                $proofExpiresAt = null;

                $this->intentRepository->update([
                    'status' => PaymentIntentStatus::SUCCEEDED,
                ], $intent->id);

                $payment = $this->paymentRepository->create([
                    'tenant_id' => (int) $invoice->tenant_id,
                    'invoice_id' => $invoice->id,
                    'payment_intent_id' => $intent->id,
                    'provider' => $gateway->provider,
                    'amount' => $externalPaymentDue,
                    'currency_id' => $invoice->currency_id,
                    'status' => $paymentStatus,
                    'metadata' => ['has_order_allocations' => true],
                ]);

                $this->mirrorOrderPaymentStatus($payment, $orderPaymentStatus);
                if ($this->container->bound(FlashSaleAllocationInterface::class)) {
                    $allocations = $this->container->make(FlashSaleAllocationInterface::class);
                    $orderIds = $this->liveInvoiceOrderIds($invoice);
                    if ($gateway->provider === PaymentGatewayProvider::COD) {
                        $allocations->acceptCod((int) $invoice->tenant_id, $orderIds);
                    } elseif ($gateway->provider === PaymentGatewayProvider::BANK_TRANSFER
                        && $allocations->hasHeldAllocations((int) $invoice->tenant_id, $orderIds)) {
                        $proofExpiresAt = now()->addHours(24);
                        $allocations->extendForBankProof((int) $invoice->tenant_id, $orderIds, $proofExpiresAt);
                        $payment->update(['metadata' => [...$payment->metadata, 'proof_expires_at' => $proofExpiresAt->toISOString()]]);
                    }
                }

                return new PaymentInitiationResult(
                    status: 'awaiting_confirmation',
                    redirectUrl: null,
                    gatewayReference: $capabilities->requiresProof ? 'proof_required' : null,
                    paymentId: (int) $payment->id,
                    proofExpiresAt: $proofExpiresAt?->toISOString(),
                );
            }, 3);
        } catch (InvoicePaymentUnavailable|PhysicalPaymentTermsFrozen $error) {
            // This manual attempt never reached collection.
            $this->intentRepository->update(['status' => PaymentIntentStatus::CANCELLED], $intent->id);
            throw $error;
        }
    }

    /**
     * Initiate zero-total settlement via system_credit, for the umbrella
     * invoice. Distinct from the untouched, still-Order-based
     * `ensureZeroTotalSettlement()` public method (kept for any caller that
     * still operates on a single order directly).
     */
    protected function initiateZeroTotalForInvoice(Invoice $invoice): PaymentInitiationResult
    {
        DB::transaction(function () use ($invoice): void {
            $locked = $this->lockInvoice($invoice);

            $existing = Payment::where('invoice_id', $invoice->id)
                ->where('provider', PaymentGatewayProvider::SYSTEM_CREDIT)
                ->first();

            if ($existing) {
                return;
            }

            $this->assertInvoicePayable($locked, '0.00');
            $this->assertFlashPaymentWindow($locked);
            $this->assertPhysicalTermsMutable($invoice);
            $this->assertNoUnresolvedHostedAttempt($locked);
            $intent = $this->createAllocatedIntent($locked, PaymentGatewayProvider::SYSTEM_CREDIT, '0.00');

            $payment = $this->paymentRepository->create([
                'tenant_id' => (int) $invoice->tenant_id,
                'invoice_id' => $invoice->id,
                'payment_intent_id' => $intent->id,
                'provider' => PaymentGatewayProvider::SYSTEM_CREDIT,
                'amount' => '0.00',
                'currency_id' => $invoice->currency_id,
                'status' => PaymentStatus::PAID,
                'paid_at' => now(),
                'metadata' => ['settled_by' => 'system_credit', 'has_order_allocations' => true],
            ]);

            // Downstream state is driven uniformly by the dispatch below:
            // ConfirmOrderOnPaymentSucceeded confirms every child order via
            // OrderService (payment_status = paid included) and
            // MarkInvoicePaidOnPaymentSucceeded moves the invoice to paid —
            // neither is duplicated here.
            $this->mirrorOrderPaymentStatus($payment, OrderPaymentStatus::PAID, ['paid_at' => now()]);

            DB::afterCommit(fn () => PaymentSucceeded::dispatch($payment->fresh()));
        });

        return new PaymentInitiationResult(
            status: 'paid',
            redirectUrl: null,
            gatewayReference: null,
        );
    }

    private function lockPayableInvoice(Invoice $invoice, string $expectedDue): void
    {
        $this->assertInvoicePayable($this->lockInvoice($invoice), $expectedDue);
    }

    private function assertFlashPaymentWindow(Invoice $invoice): void
    {
        if ($this->container->bound(FlashSaleAllocationInterface::class)
            && $this->container->make(FlashSaleAllocationInterface::class)->hasExpiredHold(
                (int) $invoice->tenant_id, $this->liveInvoiceOrderIds($invoice), now(),
            )) {
            throw new InvoicePaymentUnavailable(__('invoice::app.checkout.flash-payment-expired'));
        }
    }

    private function liveInvoiceOrderIds(Invoice $invoice): array
    {
        return $invoice->orders()->where('tenant_id', $invoice->tenant_id)
            ->where('status', '!=', OrderStatusCode::CANCELLED->value)->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }

    private function lockInvoice(Invoice $invoice): Invoice
    {
        DB::table('tenants')->where('id', $invoice->tenant_id)->lockForUpdate()->first();

        return Invoice::query()->where('tenant_id', $invoice->tenant_id)->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
    }

    private function assertInvoicePayable(Invoice $invoice, string $expectedDue): void
    {
        if (! in_array($invoice->status->value, InvoiceStatus::payableValues(), true) || $this->hasCheckoutClosingFailure($invoice)) {
            throw new InvoicePaymentUnavailable('This invoice cannot accept a payment attempt.');
        }

        if (! $invoice->orders()->where('tenant_id', $invoice->tenant_id)
            ->where('status', '!=', OrderStatusCode::CANCELLED->value)->exists()) {
            throw new InvoicePaymentUnavailable('This invoice has no open order left to pay for.');
        }

        if ($invoice->payments()->where('tenant_id', $invoice->tenant_id)->whereIn('status', [
            PaymentStatusCode::PAID->value, PaymentStatusCode::PARTIAL_REFUND->value, PaymentStatusCode::REFUNDED->value,
        ])->exists()) {
            throw new InvoicePaymentUnavailable('This invoice has already been paid and cannot accept a new payment attempt.');
        }

        if (bccomp($this->invoiceExternalPaymentDue($invoice), $expectedDue, 2) !== 0) {
            throw new InvoicePaymentUnavailable('The amount due changed. Reload the invoice before trying again.');
        }
    }

    /**
     * Process a webhook status into a payment state transition.
     */
    protected function processWebhookStatus(Payment $payment, string $status, array $normalized): ?string
    {
        if ($this->isRefundWebhookEvent($normalized, $status)) {
            return $this->routeRefundWebhook($payment, $status, $normalized) ? null : 'refund_leg_unverified';
        }

        if ($status === 'succeeded' && ($payment->metadata['has_order_allocations'] ?? false) === true) {
            $allocations = $payment->frozenOrderAllocations();
            $due = $allocations->reduce(
                fn (string $total, PaymentIntentOrderAllocation $allocation): string => bcadd($total, $allocation->external_amount, 2),
                '0.00',
            );
            $intent = $payment->paymentIntent;
            if ($allocations->isEmpty() || bccomp($due, (string) $payment->amount, 2) !== 0
                || (string) ($normalized['provider_intent_id'] ?? '') !== (string) $intent?->provider_intent_id
                || ! $this->matchesObservedAmount($payment, (string) $payment->amount, $normalized)) {
                if ($payment->status === PaymentStatus::PENDING && $intent !== null) {
                    $intent->update(['status' => PaymentIntentStatus::PROCESSING]);
                }

                return 'capture_terms_unverified';
            }
            if ($payment->invoice_id !== null && Payment::query()->where('tenant_id', $payment->tenant_id)
                ->where('invoice_id', $payment->invoice_id)->where('id', '!=', $payment->id)
                ->whereIn('status', [PaymentStatusCode::PAID->value, PaymentStatusCode::PARTIAL_REFUND->value, PaymentStatusCode::REFUNDED->value])
                ->exists()) {
                $intent?->update(['status' => PaymentIntentStatus::PROCESSING]);

                return 'duplicate_invoice_capture';
            }
        }

        match ($status) {
            'succeeded' => $this->transitionToPaid($payment, $normalized),
            'failed' => $this->transitionToFailed($payment),
            'cancelled' => $this->transitionToCancelled($payment),
            default => Log::info('Unknown webhook status received.', [
                'payment_id' => $payment->id,
                'status' => $status,
            ]),
        };

        return null;
    }

    private function matchesObservedAmount(Payment $payment, string $expectedAmount, array $normalized): bool
    {
        $amount = $normalized['amount'] ?? $normalized['refunded_amount'] ?? null;
        if ((! is_string($amount) && ! is_int($amount)) || ! preg_match('/^\d+(?:\.\d{1,2})?$/D', (string) $amount)
            || bccomp($expectedAmount, (string) $amount, 2) !== 0) {
            return false;
        }

        if (($payment->metadata['is_test'] ?? false) === true && ($normalized['is_test'] ?? false) === true) {
            return (int) ($normalized['currency_id'] ?? 0) === (int) $payment->currency_id;
        }

        return isset($normalized['currency']) && $normalized['currency'] === $payment->currency?->code;
    }

    /**
     * Detect refund-related webhook payloads (event_type prefix or status).
     *
     * @param  array<string, mixed>  $normalized
     */
    protected function isRefundWebhookEvent(array $normalized, string $status): bool
    {
        $eventType = (string) ($normalized['event_type'] ?? '');

        return str_starts_with($eventType, 'refund.')
            || $eventType === 'payment.refunded'
            || $status === 'refunded'
            || ($status === 'failed' && str_contains($eventType, 'refund'));
    }

    /**
     * A verified leg belongs to Refund. An unmatched event stays available
     * for reconciliation on the payment event ledger.
     *
     * @param  array<string, mixed>  $normalized
     */
    protected function routeRefundWebhook(Payment $payment, string $status, array $normalized): bool
    {
        if (! in_array($status, ['refunded', 'succeeded', 'failed'], true)) {
            return false;
        }

        try {
            /** @var RefundServiceInterface $refundService */
            $refundService = $this->container->make(
                RefundServiceInterface::class
            );
        } catch (BindingResolutionException) {
            return false;
        }

        $providerRefundId = isset($normalized['provider_refund_id'])
            ? (string) $normalized['provider_refund_id']
            : null;

        if ($providerRefundId === null || $providerRefundId === '') {
            return false;
        }

        $refund = $refundService->findPendingByPayment((int) $payment->id, $providerRefundId);
        if ($refund === null || (int) $refund->tenant_id !== (int) $payment->tenant_id
            || (int) $refund->currency_id !== (int) $payment->currency_id
            || ! $this->matchesObservedAmount($payment, (string) $refund->amount, $normalized)) {
            return false;
        }

        $eventType = (string) ($normalized['event_type'] ?? '');
        $failed = $status === 'failed'
            || $eventType === 'refund.failed'
            || str_ends_with($eventType, '.failed');

        if ($failed) {
            $refundService->markFailed(
                $refund,
                isset($normalized['failure_reason']) ? (string) $normalized['failure_reason'] : 'Gateway reported refund failure.',
            );
        } else {
            $refundService->markSucceeded($refund, $providerRefundId);
        }

        return true;
    }

    /**
     * Statuses a webhook-driven transition must never overwrite. Once money
     * has been captured or reversed, only an explicit refund/chargeback
     * workflow may change the outcome — not arrival order of provider
     * callbacks (BUG-002).
     */
    protected function isTerminal(PaymentStatus $status): bool
    {
        return in_array($status, [
            PaymentStatus::PAID,
            PaymentStatus::REFUNDED,
            PaymentStatus::PARTIAL_REFUND,
        ], true);
    }

    protected function transitionToPaid(Payment $payment, array $normalized): void
    {
        if ($this->isTerminal($payment->status)) {
            Log::info('Stale/duplicate succeeded webhook ignored — payment already terminal.', [
                'payment_id' => $payment->id,
                'current_status' => $payment->status->value,
            ]);

            return;
        }

        $this->paymentRepository->update([
            'status' => PaymentStatus::PAID,
            'paid_at' => now(),
            'provider_transaction_id' => $normalized['provider_transaction_id'] ?? $payment->provider_transaction_id,
        ], $payment->id);

        $this->mirrorOrderPaymentStatus($payment, OrderPaymentStatus::PAID, ['paid_at' => now()]);

        $allocations = $payment->frozenOrderAllocations();
        if ($allocations !== null) {
            $amounts = $allocations->keyBy('order_id');
            foreach ($payment->affectedOrders() as $order) {
                if ($order->status->value === 'cancelled') {
                    $this->container->make(OrderServiceInterface::class)
                        ->recordLateCancellationCapture($order, $amounts->get($order->id)->external_amount);
                }
            }
        }

        // Update intent status.
        if ($payment->payment_intent_id) {
            $this->intentRepository->update([
                'status' => PaymentIntentStatus::SUCCEEDED,
            ], $payment->payment_intent_id);
        }

        // Fire domain event — listeners wire to Order confirmation + inventory.
        // Deferred to after commit so listeners never observe an
        // in-transaction, not-yet-durable state (BUG-004).
        DB::afterCommit(fn () => PaymentSucceeded::dispatch($payment->fresh()));
    }

    protected function transitionToFailed(Payment $payment): void
    {
        if ($this->isTerminal($payment->status)) {
            Log::info('Stale/regressive failed webhook ignored — payment already terminal.', [
                'payment_id' => $payment->id,
                'current_status' => $payment->status->value,
            ]);

            return;
        }

        $this->paymentRepository->update([
            'status' => PaymentStatus::FAILED,
            'metadata' => [...($payment->metadata ?? []), 'checkout_closed_by_provider' => true],
        ], $payment->id);

        $this->mirrorOrderPaymentStatus($payment, OrderPaymentStatus::FAILED);

        if ($payment->payment_intent_id) {
            $this->intentRepository->update([
                'status' => PaymentIntentStatus::FAILED,
            ], $payment->payment_intent_id);
        }

        DB::afterCommit(fn () => PaymentFailed::dispatch($payment->fresh(), 'Webhook reported payment failed.'));
    }

    protected function transitionToCancelled(Payment $payment): void
    {
        if ($this->isTerminal($payment->status)) {
            Log::info('Stale/regressive cancellation webhook ignored — payment already terminal.', [
                'payment_id' => $payment->id,
                'current_status' => $payment->status->value,
            ]);

            return;
        }

        $this->paymentRepository->update([
            'status' => PaymentStatus::FAILED,
            'metadata' => [...($payment->metadata ?? []), 'checkout_closed_by_provider' => true],
        ], $payment->id);

        $this->mirrorOrderPaymentStatus($payment, OrderPaymentStatus::FAILED);

        if ($payment->payment_intent_id) {
            $this->intentRepository->update([
                'status' => PaymentIntentStatus::CANCELLED,
            ], $payment->payment_intent_id);
        }

        DB::afterCommit(fn () => PaymentFailed::dispatch($payment->fresh(), 'Payment cancelled by provider.'));
    }

    /**
     * Resolve the ISO currency code from the order's currency_id.
     */
    protected function resolveCurrencyCode(Order $order): string
    {
        // If the order has a currency relation, use it.
        if ($order->currency_id && $order->currency) {
            return (string) ($order->currency->code ?? 'EGP');
        }

        return 'EGP';
    }

    /** Gateway-facing amount after all internal tenders have been applied. */
    protected function externalPaymentDue(Order $order): string
    {
        return bcadd((string) ($order->external_payment_due ?? $order->grand_total), '0', 2);
    }

    protected function extractShippingData(Order $order): array
    {
        $shipping = $order->addresses()->where('type', OrderAddressTypeCode::SHIPPING->value)->first();

        if (! $shipping) {
            return [];
        }

        return [
            'first_name' => $shipping->first_name ?? '',
            'last_name' => $shipping->last_name ?? '',
            'email' => $order->user?->guest_email ?? $order->user?->email ?? '',
            'phone_number' => $shipping->phone ?? '',
            'city' => $shipping->city ?? '',
            'country' => $shipping->country ?? 'EG',
            'state' => $shipping->state ?? '',
            'postal_code' => $shipping->postal_code ?? '',
            'street' => $shipping->address_line_1 ?? '',
            'building' => $shipping->address_line_2 ?? '',
            'floor' => '',
            'apartment' => '',
        ];
    }

    protected function extractBillingData(Order $order): array
    {
        $billing = $order->addresses()->where('type', OrderAddressTypeCode::BILLING->value)->first();

        if (! $billing) {
            return [];
        }

        return [
            'first_name' => $billing->first_name ?? '',
            'last_name' => $billing->last_name ?? '',
            'email' => $order->user?->guest_email ?? $order->user?->email ?? '',
            'phone_number' => $billing->phone ?? '',
            'city' => $billing->city ?? '',
            'country' => $billing->country ?? 'EG',
            'state' => $billing->state ?? '',
            'postal_code' => $billing->postal_code ?? '',
            'street' => $billing->address_line_1 ?? '',
            'building' => $billing->address_line_2 ?? '',
            'floor' => '',
            'apartment' => '',
        ];
    }

    // ------------------------------------------------------------------
    // 079-multi-vendor-checkout: Invoice-based equivalents of the helpers
    // above. Distinct methods rather than overloads — PHP has no type-based
    // method overloading, and the Order-based helpers stay in place
    // unmodified for anything still operating on a single order directly.
    // ------------------------------------------------------------------

    protected function resolveInvoiceCurrencyCode(Invoice $invoice): string
    {
        if ($invoice->currency_id && $invoice->currency) {
            return (string) ($invoice->currency->code ?? 'EGP');
        }

        return 'EGP';
    }

    /**
     * Gateway-facing amount after all internal tenders have been applied.
     * Each live child contributes its own frozen amount after wallet and
     * gift card tenders.
     */
    protected function invoiceExternalPaymentDue(Invoice $invoice): string
    {
        // Computed from the LIVE child orders, not invoices.grand_total: a
        // child order cancelled before payment (buyer cancel of one vendor's
        // order) must not be charged. Publication rechecks the aggregate
        // under lock before using the previously quoted payable.
        $live = Order::query()
            ->where('invoice_id', $invoice->id)
            ->where('tenant_id', $invoice->tenant_id)
            ->where('status', '!=', OrderStatusCode::CANCELLED->value)
            ->selectRaw('COALESCE(SUM(grand_total), 0) AS grand_total, COALESCE(SUM(gift_card_total), 0) AS gift_card_total, COALESCE(SUM(wallet_total), 0) AS wallet_total')
            ->first();

        $tendersApplied = bcadd(
            (string) ($live?->gift_card_total ?? '0'),
            (string) ($live?->wallet_total ?? '0'),
            2,
        );

        $due = bcsub((string) ($live?->grand_total ?? '0'), $tendersApplied, 2);

        return bccomp($due, '0.00', 2) < 0 ? '0.00' : $due;
    }

    /**
     * Address snapshot of the invoice's first child order by `type`, read
     * from the eager-loaded `orders.addresses` relation (loaded once in
     * initiateOnline()) — no per-call query. All of an invoice's child
     * orders share the same checkout-time shipping/billing address (one
     * checkoutData payload per checkout), so the first order is exact, not
     * an approximation.
     */
    protected function firstInvoiceOrderAddress(Invoice $invoice, string $type): ?object
    {
        $invoice->loadMissing(['orders.addresses', 'user']);

        $firstOrder = $invoice->orders->sortBy('id')->first();

        return $firstOrder?->addresses->firstWhere('type', $type);
    }

    protected function extractInvoiceShippingData(Invoice $invoice): array
    {
        $shipping = $this->firstInvoiceOrderAddress($invoice, 'shipping');

        if (! $shipping) {
            return [];
        }

        return [
            'first_name' => $shipping->first_name ?? '',
            'last_name' => $shipping->last_name ?? '',
            'email' => $invoice->user?->guest_email ?? $invoice->user?->email ?? '',
            'phone_number' => $shipping->phone ?? '',
            'city' => $shipping->city ?? '',
            'country' => $shipping->country ?? 'EG',
            'state' => $shipping->state ?? '',
            'postal_code' => $shipping->postal_code ?? '',
            'street' => $shipping->address_line_1 ?? '',
            'building' => $shipping->address_line_2 ?? '',
            'floor' => '',
            'apartment' => '',
        ];
    }

    protected function extractInvoiceBillingData(Invoice $invoice): array
    {
        $billing = $this->firstInvoiceOrderAddress($invoice, 'billing');

        if (! $billing) {
            return [];
        }

        return [
            'first_name' => $billing->first_name ?? '',
            'last_name' => $billing->last_name ?? '',
            'email' => $invoice->user?->guest_email ?? $invoice->user?->email ?? '',
            'phone_number' => $billing->phone ?? '',
            'city' => $billing->city ?? '',
            'country' => $billing->country ?? 'EG',
            'state' => $billing->state ?? '',
            'postal_code' => $billing->postal_code ?? '',
            'street' => $billing->address_line_1 ?? '',
            'building' => $billing->address_line_2 ?? '',
            'floor' => '',
            'apartment' => '',
        ];
    }
}
