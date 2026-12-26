<?php

declare(strict_types=1);

namespace Modules\Payment\App\Services;

use App\Traits\UploadFileTrait;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Core\App\Services\ResponsiveImageService;
use Modules\Currency\App\Models\Currency;
use Modules\FlashSale\App\Contracts\FlashSaleAllocationInterface;
use Modules\GiftCard\App\Contracts\GiftCardPurchaseInterface;
use Modules\Inventory\App\Enums\InventoryReservationStatus;
use Modules\Inventory\App\Models\InventoryReservation;
use Modules\Invoice\App\Contracts\PaymentInitiatorInterface;
use Modules\Invoice\App\DTOs\PaymentInitiationResult;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Contracts\CarrierBookingHoldInterface;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\Contracts\PhysicalHandoffReadInterface;
use Modules\Order\App\Enums\OrderAddressTypeCode;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Enums\PaymentStatus as OrderPaymentStatus;
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Contracts\CodCollectionEvidenceInterface;
use Modules\Payment\App\Contracts\PaymentGatewayInterface;
use Modules\Payment\App\Contracts\PaymentOperationInterface;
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
use Modules\Payment\App\Jobs\RefundCapturedAfterCancellationJob;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentEvent;
use Modules\Payment\App\Models\PaymentGateway;
use Modules\Payment\App\Models\PaymentIntent;
use Modules\Payment\App\Models\PaymentIntentOrderAllocation;
use Modules\Payment\App\Reconciliation\CaseCheckResult;
use Modules\Payment\App\Reconciliation\CaseLedger;
use Modules\Payment\App\Reconciliation\ProviderBinding;
use Modules\Payment\App\Reconciliation\ProviderObservation;
use Modules\Payment\App\Reconciliation\ReconciliationCase;
use Modules\Payment\App\Reconciliation\ReconciliationKind;
use Modules\Payment\App\Repositories\CheckoutPaymentOperationRepository;
use Modules\Payment\App\Repositories\PaymentEventRepository;
use Modules\Payment\App\Repositories\PaymentGatewayRepository;
use Modules\Payment\App\Repositories\PaymentIntentRepository;
use Modules\Payment\App\Repositories\PaymentRepository;
use Modules\Refund\App\Contracts\RefundServiceInterface;
use Modules\Settings\App\Contracts\PlatformSettingServiceInterface;
use Modules\Wallet\App\Contracts\WalletCheckoutInterface;
use Modules\Webhook\App\Contracts\WebhookPublicationInterface;

class PaymentService extends BaseService implements PaymentInitiatorInterface, PaymentOperationInterface, PaymentServiceInterface
{
    use UploadFileTrait;

    private const VERIFIED_OBSERVATION = '_cartjoin_verified_observation';

    public function __construct(
        protected readonly PaymentRepository $paymentRepository,
        protected readonly PaymentGatewayRepository $gatewayRepository,
        protected readonly PaymentIntentRepository $intentRepository,
        protected readonly PaymentEventRepository $eventRepository,
        protected readonly Container $container,
        protected readonly PlatformSettingServiceInterface $platformSettings,
        protected readonly CheckoutPaymentOperationRepository $operations,
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->paymentRepository;
    }

    // ------------------------------------------------------------------
    // PaymentServiceInterface
    // ------------------------------------------------------------------

    public function stage(Invoice $invoice, ?string $provider): void
    {
        $amount = $this->invoiceExternalPaymentDue($invoice);
        if (! $provider && bccomp($amount, '0.00', 2) > 0) {
            $provider = $this->getActiveMethods((int) $invoice->tenant_id, $invoice->user?->is_guest === true)
                ->first()?->provider->value;
        }
        $this->operations->stage($invoice, $provider ?: null, $amount);
    }

    public function status(Invoice $invoice): ?PaymentInitiationResult
    {
        [$action, $payment, $state] = $this->paymentSnapshot($invoice);

        return $state === null ? null : new PaymentInitiationResult(
            status: $state,
            redirectUrl: $action['redirect_url'],
            gatewayReference: $action['proof_required'] ? 'proof_required' : $payment?->provider_transaction_id,
            isTest: $action['is_test'],
            paymentId: $action['payment_id'],
            proofExpiresAt: $action['proof_expires_at'],
        );
    }

    public function summary(Invoice $invoice): array
    {
        [$action, , $state] = $this->paymentSnapshot($invoice);

        return ['payment_status' => $state, 'can_retry' => $action['state'] === 'ready'];
    }

    public function summaries(int $tenantId, array $invoices): array
    {
        $terminal = [];
        $results = [];
        foreach ($invoices as $invoice) {
            abort_unless((int) $invoice->tenant_id === $tenantId, 404);
            if (in_array($invoice->status->value, InvoiceStatus::payableValues(), true)) {
                // Open purchases still need the live stock, tender and provider checks.
                $results[$invoice->id] = $this->summary($invoice);
            } else {
                $terminal[] = (int) $invoice->id;
            }
        }

        $payments = $this->paymentRepository->checkoutPayments($tenantId, $terminal, ['invoice_id', 'status']);
        foreach ($terminal as $id) {
            $results[$id] = ['payment_status' => $payments[$id]->status->value ?? null, 'can_retry' => false];
        }

        return $results;
    }

    public function canRetry(Invoice $invoice): bool
    {
        return $this->summary($invoice)['can_retry'];
    }

    public function initiate(Invoice $invoice, ?string $provider = null): PaymentInitiationResult
    {
        $operation = $this->operations->forInvoice($invoice)->first();
        if ($operation) {
            if (! $operation->pending() || ($provider && $operation->method() !== $provider)) {
                throw new InvoicePaymentUnavailable(__('payment::app.payment-attempt-unresolved'));
            }
            $provider = $operation->method();
        }
        try {
            return $this->initiateAttempt($invoice, $provider, null);
        } catch (\InvalidArgumentException|CurrencyMismatchException $error) {
            // Configuration/eligibility rejected before an intent was committed.
            // No unattended attempts after this point. Offer an explicit resume.
            if ($operation) {
                $this->operations->forInvoice($invoice)->whereNull('payment_intent_id')->update(['blocked_at' => now()]);
            }
            throw $error;
        }
    }

    /** Only the order-cancellation listener may replace a local, unpaid COD attempt. */
    public function replaceCancelledCod(Invoice $invoice, int $paymentId): void
    {
        $this->initiateAttempt($invoice, PaymentGatewayProvider::COD->value, $paymentId);
    }

    private function initiateAttempt(Invoice $invoice, ?string $provider, ?int $retryAfter): PaymentInitiationResult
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
        $this->assertGiftCardPurchasePayment($invoice, $provider);

        // Zero-total shortcut — settle immediately via system_credit.
        $externalPaymentDue = $this->invoiceExternalPaymentDue($invoice);
        if (bccomp($externalPaymentDue, '0.00', 2) === 0) {
            return $this->initiateZeroTotalForInvoice($invoice, $retryAfter);
        }

        // Serialize concurrent initiation for the same invoice — a double
        // click or retried client must not both reach the "no open attempt
        // yet" check and each create their own provider-side intent
        // (BUG-005). The lease covers the provider calls for this invoice only;
        // a caller that can't acquire it within the wait window fails fast
        // rather than silently duplicating the attempt.
        return Cache::lock("payment:initiate:invoice:{$invoice->id}", 120)
            ->block(5, fn () => $this->initiateLocked($invoice, $provider, $externalPaymentDue, $retryAfter));
    }

    private function assertGiftCardPurchasePayment(Invoice $invoice, ?string $provider): void
    {
        if (! $invoice->orders()->where('is_gift_card_purchase', 1)->exists()) {
            return;
        }
        if (! in_array($provider, ['paymob', 'paymob_apple_pay'], true)) {
            throw new \InvalidArgumentException(__('giftcard::purchase.online_required'));
        }
        if (! $this->giftCardPaymentOpen($invoice)) {
            throw new \InvalidArgumentException(__('giftcard::purchase.payment_closed'));
        }
    }

    private function giftCardPaymentOpen(Invoice $invoice): bool
    {
        return $this->container->make(GiftCardPurchaseInterface::class)
            ->paymentOpen((int) $invoice->tenant_id, (int) $invoice->id);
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

    protected function initiateLocked(Invoice $invoice, ?string $provider, string $externalPaymentDue, ?int $retryAfter): PaymentInitiationResult
    {
        $this->assertPhysicalTermsMutable($invoice);
        $this->assertGiftCardPurchasePayment($invoice, $provider);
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
        // spawning a second provider-side intent. Separate guards below
        // enforce the retry deadline and block unverified expiry.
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
        $isGuest = $invoice->user?->is_guest === true;
        $gateways = $this->getActiveMethods($tenantId, $isGuest);

        // BE-3 item 5: a guest pays with exactly the method list the
        // storefront's GET payment/methods shows them — restricted guests
        // get COD only, so a Paymob choice must be refused here at the same
        // choke point every initiation (pay, resume, checkout) flows through.
        if ($isGuest && $gateways->isEmpty()) {
            throw new \InvalidArgumentException(__('payment::app.payment.no-gateway-configured'));
        }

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
        $onlineMetadata = $capabilities->kind === GatewayKind::ONLINE ? [
            'provider_binding_fingerprint' => ProviderBinding::fingerprint($gateway),
            'is_test' => $driver instanceof TestPaymobGateway,
        ] : [];
        $intent = DB::transaction(function () use ($invoice, $gateway, $externalPaymentDue, $applePay, $onlineMetadata, $driver, $retryAfter): PaymentIntent|PaymentInitiationResult {
            $this->lockPayableInvoice($invoice, $externalPaymentDue);
            $this->assertPhysicalTermsMutable($invoice);
            $this->assertFlashPaymentWindow($invoice);
            $this->assertNoUnresolvedHostedAttempt($invoice);
            // BE-3 item 4: the manual-attempt (COD / bank transfer) check
            // also runs INSIDE the locked transaction. The cache lease above
            // is advisory (per-node stores and its 120s TTL are both real),
            // so two concurrent initiations must not both pass the
            // outside-the-txn gate and create two open attempts.
            $this->assertNoOpenAttempt($invoice);

            if ($onlineMetadata !== []) {
                $currentGateway = $this->gatewayRepository->findById((int) $gateway->id, (int) $invoice->tenant_id, lock: true);
                if (! $currentGateway->is_active || ProviderBinding::fingerprint($currentGateway) !== $onlineMetadata['provider_binding_fingerprint']) {
                    throw new InvoicePaymentUnavailable(__('payment::app.gateway-configuration-changed'));
                }
            }

            $intent = $this->createAllocatedIntent($invoice, $gateway->provider, $externalPaymentDue, $applePay, $onlineMetadata, $retryAfter);

            // A local payment has no external work. Publishing it atomically
            // removes the crash/race window between the two inserts.
            return $onlineMetadata === []
                ? $this->initiateManual($invoice, $gateway, $driver, $intent, $externalPaymentDue)
                : $intent;
        }, 3);

        // Branch on capabilities()->kind — never provider-name strings.
        // The single `$externalPaymentDue` computed by initiate() flows all
        // the way down — intent, gateway payload and payment row must agree
        // on one amount. Locked checks reject stale amounts before publication.
        return $intent instanceof PaymentInitiationResult ? $intent
            : $this->initiateOnline($invoice, $gateway, $driver, $intent, $externalPaymentDue, $applePay);
    }

    public function getActiveMethods(int $tenantId, bool $guest = false): Collection
    {
        $allowlist = PaymentGatewayProvider::parseAllowlist(
            $this->platformSettings->get('payment_providers_enabled'),
        );

        return $this->gatewayRepository->getActive($tenantId)
            ->filter(static fn (PaymentGateway $gateway): bool => (! $guest || $gateway->provider === PaymentGatewayProvider::COD)
                && ($allowlist === [] || in_array($gateway->provider->value, $allowlist, true)))
            ->filter(function (PaymentGateway $gateway): bool {
                $isPaymob = $gateway->provider === PaymentGatewayProvider::PAYMOB;
                $isTest = $isPaymob && TestPaymobGateway::enabled();
                try {
                    $methods = $isPaymob && ! $isTest ? PaymobGateway::hostedMethods($gateway->decryptConfig() ?? []) : [];
                } catch (DecryptException) {
                    Log::warning('Buyer payment gateway credentials are unreadable.', [
                        'tenant_id' => (int) $gateway->tenant_id,
                        'gateway_id' => (int) $gateway->id,
                    ]);

                    return false;
                }

                $gateway->setAttribute('is_test_adapter', $isTest);
                $gateway->setAttribute('hosted_methods', array_values($methods));

                return true;
            })->values();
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
        $invoice = $order->invoice()->where('tenant_id', $tenantId)->where('user_id', $userId)->firstOrFail();
        $action = $this->paymentAction($invoice);
        if ($action['state'] !== 'ready') {
            throw new InvoicePaymentUnavailable(__('payment::app.payment-attempt-unresolved'));
        }

        return $this->initiateAttempt($invoice, $provider, (int) $action['payment_id']);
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
            $this->initiateAttempt($invoice, $provider ?? $action['provider'], (int) $action['payment_id']);
        } catch (\Throwable $error) {
            // A parallel resume can have published an open attempt already.
            $action = $this->customerInvoicePaymentAction($invoiceId, $tenantId, $userId);
            if ($action['state'] === 'ready') {
                throw $error;
            }

            return $action;
        }

        return $this->customerInvoicePaymentAction($invoiceId, $tenantId, $userId);
    }

    private function customerInvoice(int $invoiceId, int $tenantId, int $userId): Invoice
    {
        return Invoice::query()->where('tenant_id', $tenantId)->where('user_id', $userId)->findOrFail($invoiceId);
    }

    private function paymentAction(Invoice $invoice): array
    {
        return $this->paymentSnapshot($invoice)[0];
    }

    /** @return array{array, ?Payment, ?string} Action and checkout summary from the same observation. */
    private function paymentSnapshot(Invoice $invoice): array
    {
        $payment = $this->paymentRepository->checkoutPayments((int) $invoice->tenant_id, [(int) $invoice->id])[$invoice->id] ?? null;
        $intent = PaymentIntent::query()->where('tenant_id', $invoice->tenant_id)
            ->where('invoice_id', $invoice->id)->latest('id')->first();
        $redirect = $payment?->metadata['redirect_url'] ?? null;
        $isTest = ($payment?->metadata['is_test'] ?? false) === true;
        $operation = $this->operations->forInvoice($invoice)->first();
        $expired = $intent?->expires_at?->isPast() === true;
        $closed = $invoice->status === InvoiceStatus::CANCELLED
            || ! $invoice->orders()->where('tenant_id', $invoice->tenant_id)
                ->where('status', '!=', OrderStatusCode::CANCELLED->value)->exists();
        $state = match (true) {
            $closed => 'closed',
            in_array($payment?->status, [PaymentStatus::PAID, PaymentStatus::PARTIAL_REFUND, PaymentStatus::REFUNDED], true)
                || ! in_array($invoice->status->value, InvoiceStatus::payableValues(), true) => 'paid',
            in_array($payment?->status, [PaymentStatus::AWAITING_CONFIRMATION, PaymentStatus::PENDING_APPROVAL], true) => 'awaiting_confirmation',
            $payment?->status === PaymentStatus::PENDING && ! $expired && ($redirect || $isTest)
                && $intent?->status !== PaymentIntentStatus::PROCESSING => 'requires_action',
            $operation?->pending() || $payment?->status === PaymentStatus::PENDING || $this->unresolvedHostedAttemptExists($invoice) => 'reconciling',
            $this->hasCheckoutClosingFailure($invoice) => 'closed',
            $this->physicalTermsFrozen($invoice) => 'closed',
            default => 'ready',
        };

        $reason = null;
        if ($state === 'reconciling' && ($intent?->status === PaymentIntentStatus::PROCESSING
            || ($intent?->status === PaymentIntentStatus::PENDING && $intent->created_at?->lte(now()->subMinutes(10)))
            || ($expired && (int) $payment?->inquiry_attempts >= $this->inquiryLimit()))) {
            $reason = 'payment-review';
        }
        if (in_array($state, ['ready', 'requires_action'], true)
            && ($payment?->status === PaymentStatus::EXPIRED || $this->hasReleasedStock($invoice))) {
            $state = $state === 'ready' ? 'closed' : 'reconciling';
            $reason = 'stock-hold-released';
        }
        if (in_array($state, ['ready', 'requires_action'], true) && $invoice->orders()->where('is_gift_card_purchase', 1)->exists()
            && ! $this->giftCardPaymentOpen($invoice)) {
            $state = $state === 'ready' ? 'closed' : 'reconciling';
            $reason = 'gift-card-purchase-payment-closed';
        }
        if (in_array($state, ['ready', 'requires_action'], true)) {
            $walletOrders = $invoice->orders()->where('tenant_id', $invoice->tenant_id)
                ->where('status', '!=', OrderStatusCode::CANCELLED->value)->where('wallet_total', '>', 0)->orderBy('id')->get();
            if ($walletOrders->contains(fn (Order $order): bool => ! $this->walletCanFundOrder($order))) {
                $state = $state === 'ready' ? 'closed' : 'reconciling';
                $reason = 'wallet-authorization-unavailable';
            }
        }
        if ($state === 'ready' && bccomp($this->invoiceExternalPaymentDue($invoice), '0.00', 2) > 0
            && $this->getActiveMethods((int) $invoice->tenant_id, $invoice->loadMissing('user')->user?->is_guest === true)->isEmpty()) {
            $state = 'closed';
            $reason = 'payment-method-unavailable';
        }

        $status = match ($state) {
            'reconciling' => $reason === 'payment-review' ? 'review' : 'pending',
            'requires_action' => 'requires_action',
            default => $payment?->status->value,
        };

        $action = [
            'state' => $state,
            'reason_code' => $reason,
            'provider' => $intent?->metadata['requested_provider'] ?? $payment?->provider->value ?? $intent?->provider ?? $operation?->method(),
            'redirect_url' => $state === 'requires_action' ? $redirect : null,
            'proof_required' => $state === 'awaiting_confirmation' && $payment?->provider === PaymentGatewayProvider::BANK_TRANSFER
                && $payment->status === PaymentStatus::AWAITING_CONFIRMATION,
            'proof_expires_at' => $payment?->metadata['proof_expires_at'] ?? null,
            'is_test' => $isTest,
            'test_actions_available' => $isTest && TestPaymobGateway::enabled() && $state === 'requires_action',
            'payment_id' => $payment?->id,
        ];

        return [$action, $payment, $status];
    }

    private function hasReleasedStock(Invoice $invoice, bool $lock = false): bool
    {
        return InventoryReservation::query()->where('tenant_id', $invoice->tenant_id)
            ->where('referenceable_type', (new Order)->getMorphClass())
            ->whereIn('referenceable_id', $this->liveInvoiceOrderIds($invoice))
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->orderBy('id')->get(['status'])
            ->contains(fn (InventoryReservation $row) => $row->status === InventoryReservationStatus::RELEASED);
    }

    private function walletCanFundOrder(Order $order, bool $lock = false): bool
    {
        $amount = (string) ($order->wallet_total ?? '0.00');

        return bccomp($amount, '0', 2) === 0 || ($order->user_id !== null
            && $this->container->make(WalletCheckoutInterface::class)->canFundOrder(
                (int) $order->tenant_id, (int) $order->user_id, (int) $order->id, (int) $order->currency_id, $amount, $lock,
            ));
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
        return $this->retryDeadline($invoice)?->lte(now()) === true;
    }

    private function retryDeadline(Invoice $invoice): ?CarbonInterface
    {
        // The first decline fixes the deadline. Enforce it under the invoice
        // lock too, even when the cancellation sweep has not yet run.
        $case = $this->container->make(CaseLedger::class)->query('payment')
            ->where('tenant_id', $invoice->tenant_id)->where('invoice_id', $invoice->id)
            ->where('kind', ReconciliationKind::DECLINE_INVOICE_FINALIZATION->value)->first();

        if (! $case) {
            return null;
        }

        // Once the cleanup worker has attempted cancellation, its due_at is
        // a backoff time, never permission for the buyer to try again.
        return $case->attempts > 0 ? $case->opened_at : ($case->due_at ?? $case->opened_at);
    }

    private function assertNoUnresolvedHostedAttempt(Invoice $invoice): void
    {
        if ($this->unresolvedHostedAttemptExists($invoice)) {
            throw new InvoicePaymentUnavailable(__('payment::app.payment-attempt-unresolved'));
        }
    }

    /**
     * Recheck under the invoice lock after acquiring the advisory lease.
     */
    private function assertNoOpenAttempt(Invoice $invoice): void
    {
        if (Payment::query()->where('invoice_id', $invoice->id)
            ->whereIn('status', [
                PaymentStatusCode::PENDING->value,
                PaymentStatusCode::AWAITING_CONFIRMATION->value,
                PaymentStatusCode::PENDING_APPROVAL->value,
            ])
            ->exists()
        ) {
            throw new InvoicePaymentUnavailable(__('payment::app.payment-attempt-unresolved'));
        }
    }

    private function createAllocatedIntent(
        Invoice $invoice,
        PaymentGatewayProvider $provider,
        string $externalDue,
        bool $applePay = false,
        array $providerMetadata = [],
        ?int $retryAfter = null,
    ): PaymentIntent {
        $operation = $this->operations->reserve($invoice, $provider, $externalDue, $retryAfter);
        if ($this->hasReleasedStock($invoice, lock: true)
            || $invoice->payments()->where('tenant_id', $invoice->tenant_id)
                ->where('status', PaymentStatusCode::EXPIRED->value)->exists()) {
            throw new InvoicePaymentUnavailable(__('payment::app.payment-terms-frozen'));
        }
        $intent = $this->intentRepository->create([
            'tenant_id' => $invoice->tenant_id,
            'invoice_id' => $invoice->id,
            'provider' => $provider,
            'amount' => $externalDue,
            'currency_id' => $invoice->currency_id,
            'status' => $provider === PaymentGatewayProvider::SYSTEM_CREDIT ? PaymentIntentStatus::SUCCEEDED : PaymentIntentStatus::PENDING,
            'metadata' => [
                'merchant_attempt_reference' => $operation?->reference ?? (string) Str::uuid(),
                'requested_provider' => $applePay ? 'paymob_apple_pay' : $provider->value,
                ...$providerMetadata,
            ],
        ]);
        $allocations = [];
        $allocatedTotal = '0.00';
        foreach ($invoice->orders()->where('tenant_id', $invoice->tenant_id)
            ->where('status', '!=', OrderStatusCode::CANCELLED->value)->orderBy('id')->get() as $order) {
            if ((int) $order->currency_id !== (int) $invoice->currency_id) {
                throw new InvoicePaymentUnavailable(__('payment::app.payment-terms-frozen'));
            }

            if (! $this->walletCanFundOrder($order, lock: true)) {
                throw new InvoicePaymentUnavailable(__('wallet::app.wallet-hold-terminal'));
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
        $operation?->update(['payment_intent_id' => $intent->id]);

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
        unset($payload[self::VERIFIED_OBSERVATION], $payload['_cartjoin_reconciliation'], $payload['_cartjoin_payment_id']);
        // Card tokens are retrieved directly from Paymob for returning customers.
        // A token notification is never a financial transaction or an audit payload.
        if ($providerEnum === PaymentGatewayProvider::PAYMOB && ($payload['type'] ?? null) === 'TOKEN') {
            return true;
        }
        if ($providerEnum === PaymentGatewayProvider::PAYMOB && ! is_array($payload['obj'] ?? null)) {
            return false;
        }
        $driver = $this->resolveDriver($providerEnum);

        // Normalize first. This is a pure transformation of the payload — it
        // writes nothing — and it is the only way to learn WHICH payment the
        // event refers to, which in turn tells us which tenant's credentials
        // the signature must be checked against. Gateway accounts are per
        // tenant, so there is no single secret we could verify against first.
        $normalized = $this->normalizeProviderEvent($providerEnum, $driver, $payload);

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
            ]);

            // Quarantine under a namespace that is structurally disjoint from
            // the authoritative dedupe key below ("orphan:" prefix). An
            // attacker who predicts/replays an event ID can therefore only
            // ever collide with other orphans, never suppress the real,
            // signed event that later matches a payment. The signature is
            // deliberately NOT verified here: with no matched payment there
            // is no tenant, and therefore no secret to verify against. The
            // row is inert — it carries no tenant and drives no transition.
            // BE-3 item 4: the raw payload is retained (redacted) so the
            // reconciliation replay can re-resolve and process it once a
            // payment/intent becomes resolvable later.
            $orphanKey = "orphan:{$provider}:{$normalized['provider_event_id']}";

            $this->createEventIdempotently([
                'tenant_id' => null,
                'provider' => $provider,
                'event_type' => $normalized['event_type'],
                'provider_event_id' => $normalized['provider_event_id'],
                'payload' => $this->redactProviderPayload($payload),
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

        try {
            $verified = $gateway && $driver->verifyWebhookSignature($gateway, $request, $rawBody);
        } catch (DecryptException) {
            $verified = false;
        }

        if (! $verified) {
            Log::warning('Payment webhook signature verification failed.', [
                'provider' => $provider,
                'payment_id' => $payment->id,
                'tenant_id' => $payment->tenant_id,
                'gateway_configured' => (bool) $gateway,
            ]);

            return false;
        }

        $binding = ProviderBinding::fingerprint($gateway);
        $fingerprint = $this->observationFingerprint($normalized);
        $payload = $this->redactProviderPayload($payload);
        $payload[self::VERIFIED_OBSERVATION] = [
            'payment_id' => (int) $payment->id,
            'binding_fingerprint' => $binding,
            'normalized_fingerprint' => $fingerprint,
            'proof' => $this->observationProof($payment, $binding, $fingerprint),
        ];
        // Authoritative idempotency key is scoped to the verified tenant, so
        // two tenants' merchant accounts can never collide even if a
        // provider ever reused an event ID across accounts.
        $idempotencyKey = "{$payment->tenant_id}:{$provider}:{$normalized['provider_event_id']}";
        if (in_array($normalized['status'], ['unknown', 'failed', 'cancelled'], true)) {
            // A provider can update the same transaction from pending or
            // failed to captured. Retain both observations independently.
            $idempotencyKey .= ':'.$normalized['status'];
        }

        if ($existing = $this->eventRepository->findByIdempotencyKey($idempotencyKey)) {
            $previous = $existing->payload[self::VERIFIED_OBSERVATION] ?? null;
            if (! isset($existing->payload['_cartjoin_reconciliation'])
                || $previous === $payload[self::VERIFIED_OBSERVATION]) {
                return true;
            }

            // A reviewed event can acquire corrected signed evidence while
            // preserving the original processing receipt.
            $idempotencyKey = 'verified:'.hash('sha256', $idempotencyKey.':'.$binding.':'.$fingerprint);
            if ($this->eventRepository->findByIdempotencyKey($idempotencyKey)) {
                return true;
            }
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
        $binding = ProviderBinding::fingerprint($gateway);

        return DB::transaction(function () use ($intent, $provider, $normalized, $binding, $reference): ?Payment {
            DB::table('tenants')->where('id', $intent->tenant_id)->lockForUpdate()->first();
            $intent = PaymentIntent::query()->where('tenant_id', $intent->tenant_id)->lockForUpdate()->findOrFail($intent->id);
            $payment = Payment::query()->where('tenant_id', $intent->tenant_id)->where('payment_intent_id', $intent->id)->first();
            if ($payment !== null) {
                return $payment;
            }

            $candidate = new Payment(['tenant_id' => $intent->tenant_id, 'currency_id' => $intent->currency_id]);
            $retainedBinding = $intent->metadata['provider_binding_fingerprint'] ?? null;
            if ($intent->status !== PaymentIntentStatus::PROCESSING
                || $intent->provider_intent_id !== $reference
                || ! is_string($retainedBinding) || ! hash_equals($retainedBinding, $binding)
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
            $matches = Payment::query()->where('provider', $provider)
                ->where('provider_transaction_id', $normalized['provider_transaction_id'])->limit(2)->get();
            if ($matches->isNotEmpty()) {
                return $matches->count() === 1 ? $matches->first() : null;
            }
        }

        if (! empty($normalized['provider_intent_id'])) {
            $matches = PaymentIntent::query()->where('provider', $provider)
                ->where('provider_intent_id', $normalized['provider_intent_id'])->limit(2)->get();
            if ($matches->count() === 1) {
                $intent = $matches->first();
                $payments = Payment::query()->where('tenant_id', $intent->tenant_id)
                    ->where('provider', $provider)->where('payment_intent_id', $intent->id)->limit(2)->get();

                return $payments->count() === 1 ? $payments->first() : null;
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
        if (! is_string($path)) {
            throw new \RuntimeException('Could not store the payment proof.');
        }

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
            $this->deleteFile($path, $disk);

            throw $e;
        }

        // A re-upload replaces the previous evidence; the old object is no
        // longer referenced by any Payment row, so it must not linger.
        if ($previousPath && $previousPath !== $path) {
            $this->deleteFile($previousPath, $disk);
        }

        if (ResponsiveImageService::supportsMime($file->getMimeType())) {
            ResponsiveImageService::queue($disk, $path, true);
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

            // BE-2 items 1 + 2: manual approval is a settlement path. The
            // numberless DRAFT becomes a numbered ISSUED document, and the
            // stored amounts are recomputed from the (just-updated) payment
            // ledger — before PaymentSucceeded drives the queued mark-paid
            // listener, so the status decision there is amount-driven.
            if ($payment->invoice_id !== null) {
                // finalizeDraft: a manual approval is a settlement path just
                // like the zero-total settle below — the numberless DRAFT
                // becomes a numbered ISSUED document synchronously, under
                // this same tenant + invoice lock, so it can never reach
                // PAID (here or via the queued listener) without a number.
                $this->settleInvoiceAmounts((int) $payment->tenant_id, (int) $payment->invoice_id, finalizeDraft: true);
            }

            $paid = $payment->fresh();

            // Fire domain event through the same path as an online capture so
            // downstream listeners (order confirmation, inventory capture)
            // run only once the transaction is durable.
            app(WebhookPublicationInterface::class)->publishAfterCommit(new PaymentSucceeded($paid));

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
                DB::afterCommit(fn () => $this->deleteFile($previousPath, $disk));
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
            $order = Order::where('tenant_id', $order->tenant_id)->whereKey($order->id)->lockForUpdate()->firstOrFail();

            $existing = Payment::where('order_id', $order->id)
                ->where('provider', PaymentGatewayProvider::SYSTEM_CREDIT)
                ->first();

            if ($existing) {
                return;
            }

            if (bccomp($this->externalPaymentDue($order), '0.00', 2) !== 0 || ! $this->walletCanFundOrder($order, lock: true)
                || in_array($order->status, [OrderStatus::CANCELLED, OrderStatus::REFUNDED], true)) {
                throw new InvoicePaymentUnavailable(__('payment::app.payment-terms-frozen'));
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
            $order->forceFill([
                'payment_status' => OrderPaymentStatus::PAID,
                'paid_at' => now(),
                'settlement_requested_at' => now(),
            ])->save();

            app(WebhookPublicationInterface::class)->publishAfterCommit(new PaymentSucceeded($payment->fresh()));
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
            $tenantId = PaymentEvent::query()->whereKey($eventId)->value('tenant_id');
            if ($tenantId === null) {
                return;
            }
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first();
            $event = PaymentEvent::query()->where('tenant_id', $tenantId)->lockForUpdate()->find($eventId);
            if (! $event || $event->processed) {
                return;
            }

            $payment = Payment::query()->where('tenant_id', $tenantId)->lockForUpdate()->findOrFail($paymentId);
            if ($event->provider !== $payment->provider->value) {
                throw new \LogicException('Payment event does not belong to this payment scope.');
            }

            $payload = $event->payload ?? [];
            $retained = isset($payload[self::VERIFIED_OBSERVATION]);
            $trusted = $normalized;
            if (! $retained && str_starts_with((string) $event->idempotency_key, 'orphan:')) {
                $trusted = null;
            } elseif ($retained) {
                $trusted = $this->retainedObservation($event, $payment);
            } elseif (is_array($payload['obj'] ?? null)) {
                $trusted = $this->normalizeProviderEvent($payment->provider, $this->resolveDriver($payment->provider), $payload);
            }
            if (! $retained && str_starts_with($event->event_type, 'test.') && ($normalized['is_test'] ?? false) === true) {
                $gateway = $this->gatewayRepository->findByProvider((int) $tenantId, $payment->provider);
                if ($gateway !== null) {
                    $trusted['_binding_fingerprint'] = ProviderBinding::fingerprint($gateway);
                }
            }
            $review = $trusted === null ? 'provider_observation_unverified'
                : $this->processWebhookStatus($payment, $trusted['status'], $trusted);
            $refundEvent = $this->isRefundWebhookEvent(['event_type' => $event->event_type], 'unknown')
                || ($trusted !== null && $this->isRefundWebhookEvent($trusted, $trusted['status']));
            $area = $refundEvent && $this->container->bound(RefundServiceInterface::class) ? 'refund' : 'payment';
            if ($review !== null) {
                $this->container->make(CaseLedger::class)->open(
                    $area, (int) $tenantId, $area.'_event_review', 'event:'.$event->id,
                    [...$this->reconciliationPaymentSources($payment), 'payment_event_id' => (int) $event->id],
                    $review,
                );
                $event->update(['payload' => [...$payload,
                    '_cartjoin_reconciliation' => $review, '_cartjoin_payment_id' => (int) $payment->id]]);
            } else {
                $this->resolveHostedIntentCase($payment, $trusted);
                if ($retained) {
                    $this->container->make(CaseLedger::class)->resolve(
                        $area, (int) $tenantId, $area.'_event_review', 'event:'.$event->id, 'provider_outcome_verified',
                    );
                }
            }

            $this->eventRepository->markProcessed($eventId);
        });
    }

    private function normalizeProviderEvent(PaymentGatewayProvider $provider, PaymentGatewayInterface $driver, array $payload): array
    {
        $normalized = $driver->handleWebhook($payload);
        if ($provider === PaymentGatewayProvider::PAYMOB && ($normalized['status'] ?? null) === 'succeeded'
            && filter_var(data_get($payload, 'obj.is_auth'), FILTER_VALIDATE_BOOLEAN)
            && ! filter_var(data_get($payload, 'obj.is_capture'), FILTER_VALIDATE_BOOLEAN)) {
            $normalized['status'] = 'unknown';
            $normalized['event_type'] = 'payment.authorized';
        }

        return $normalized;
    }

    private function observationFingerprint(array $normalized): string
    {
        ksort($normalized);

        return hash('sha256', json_encode($normalized, JSON_THROW_ON_ERROR));
    }

    private function observationProof(Payment $payment, string $binding, string $fingerprint): string
    {
        $key = config('app.key');
        if (! is_string($key) || $key === '') {
            throw new \LogicException('Payment event attestation requires the application key.');
        }

        return hash_hmac('sha256', json_encode([
            'payment-provider-observation-v1', (int) $payment->tenant_id, (int) $payment->id,
            $payment->provider->value, $binding, $fingerprint,
        ], JSON_THROW_ON_ERROR), $key);
    }

    private function retainedObservation(PaymentEvent $event, Payment $payment): ?array
    {
        $verified = $event->payload[self::VERIFIED_OBSERVATION] ?? null;
        if ((int) $event->tenant_id !== (int) $payment->tenant_id || $event->provider !== $payment->provider->value
            || ! is_array($verified) || ($verified['payment_id'] ?? null) !== (int) $payment->id
            || ! is_string($verified['binding_fingerprint'] ?? null) || ! is_string($verified['normalized_fingerprint'] ?? null)
            || ! is_string($verified['proof'] ?? null)
            || ! hash_equals($this->observationProof($payment, $verified['binding_fingerprint'], $verified['normalized_fingerprint']), $verified['proof'])
            || ($payment->metadata['is_test'] ?? false) === true) {
            return null;
        }

        $normalized = $this->normalizeProviderEvent($payment->provider, $this->resolveDriver($payment->provider), $event->payload);
        if (! hash_equals($verified['normalized_fingerprint'], $this->observationFingerprint($normalized))
            || (string) ($normalized['provider_event_id'] ?? '') !== (string) $event->provider_event_id) {
            return null;
        }

        $originalBinding = $payment->paymentIntent?->metadata['provider_binding_fingerprint'] ?? null;
        if ($originalBinding !== null && (! is_string($originalBinding) || ! hash_equals($originalBinding, $verified['binding_fingerprint']))) {
            return null;
        }

        return [...$normalized, '_binding_fingerprint' => $verified['binding_fingerprint']];
    }

    private function reconciliationPaymentSources(Payment $payment): array
    {
        return [
            'payment_id' => $payment->id,
            'payment_intent_id' => $payment->payment_intent_id,
            'invoice_id' => $payment->invoice_id,
            'order_id' => $payment->order_id,
            'provider' => $payment->provider->value,
            'amount' => $payment->amount,
            'currency_id' => $payment->currency_id,
        ];
    }

    private function resolveHostedIntentCase(Payment $payment, array $normalized): void
    {
        $status = $normalized['status'];
        if ($payment->payment_intent_id !== null && in_array($status, ['succeeded', 'failed', 'cancelled'], true)
            && ! $this->isRefundWebhookEvent($normalized, $status)) {
            $this->container->make(CaseLedger::class)->resolve(
                'payment', (int) $payment->tenant_id, 'hosted_attempt_unknown', 'intent:'.$payment->payment_intent_id,
                'provider_outcome_verified',
            );
        }
    }

    /** Re-adjudicate a trusted observation while preserving its original receipt. */
    public function reconcileRetainedObservation(ReconciliationCase $case, int $eventId): CaseCheckResult
    {
        $isRefund = str_starts_with($case->kind, 'refund_');
        $scope = ['tenant_id' => $case->tenant_id];
        $event = PaymentEvent::query()->where($scope)->find($eventId);
        $attestedPaymentId = $event?->payload[self::VERIFIED_OBSERVATION]['payment_id'] ?? null;
        if (! is_int($attestedPaymentId)
            || ($case->payment_id !== null && (int) $case->payment_id !== $attestedPaymentId)) {
            return new CaseCheckResult('needs_review', 'trusted_observation_required');
        }

        if ($case->payment_event_id !== null && (int) $case->payment_event_id !== $eventId) {
            $original = PaymentEvent::query()->where($scope)->find($case->payment_event_id);
            if ($original === null || $original->provider !== $event->provider
                || (string) $original->provider_event_id !== (string) $event->provider_event_id) {
                return new CaseCheckResult('needs_review', 'provider_observation_scope_mismatch');
            }
        }

        return $this->container->make(CaseLedger::class)->applyEvidence(
            $case,
            'payment-event:'.$eventId,
            function () use ($case, $scope, $eventId, $isRefund, $attestedPaymentId): CaseCheckResult {
                $event = PaymentEvent::query()->where($scope)->lockForUpdate()->findOrFail($eventId);
                $payment = Payment::query()->where($scope)->lockForUpdate()->find($attestedPaymentId);
                if ($payment === null || ! $this->matchesCasePayment($case, $payment)) {
                    return new CaseCheckResult('needs_review', 'provider_observation_scope_mismatch');
                }
                $normalized = $this->retainedObservation($event, $payment);
                if ($normalized === null || $isRefund !== $this->isRefundWebhookEvent($normalized, $normalized['status'])) {
                    return new CaseCheckResult('needs_review', 'provider_observation_scope_mismatch');
                }

                if ($isRefund) {
                    $review = $this->routeRefundWebhook($payment, $normalized['status'], $normalized,
                        requireDispatchBinding: true,
                        expectedRefundId: $case->refund_id === null ? null : (int) $case->refund_id,
                    ) ? null : 'refund_leg_unverified';
                } else {
                    $originalBinding = $payment->paymentIntent?->metadata['provider_binding_fingerprint'] ?? null;
                    if (! is_string($originalBinding) || $originalBinding === '') {
                        return new CaseCheckResult('needs_review', 'original_provider_binding_unavailable');
                    }
                    if (! in_array($normalized['status'], ['succeeded', 'failed', 'cancelled'], true)
                        || ! $this->matchesObservedAmount($payment, (string) $payment->amount, $normalized)) {
                        return new CaseCheckResult('needs_review', 'capture_terms_unverified');
                    }
                    $review = $this->processWebhookStatus($payment, $normalized['status'], $normalized);
                }

                if ($review !== null) {
                    return new CaseCheckResult('needs_review', $review);
                }
                $this->resolveHostedIntentCase($payment, $normalized);

                return new CaseCheckResult('resolved', 'provider_outcome_verified');
            },
            ['payment_event_id' => $eventId],
        );
    }

    public function reconcileProviderObservation(ReconciliationCase $case, ProviderObservation $observation): CaseCheckResult
    {
        if (trim($observation->evidenceId) === '' || $case->payment_intent_id === null || $observation->tenantId !== (int) $case->tenant_id
            || $observation->provider !== $case->provider
            || ! in_array($observation->status, ['captured', 'declined', 'cancelled'], true)
            || ($observation->status === 'captured' && ! $observation->providerTransactionId)) {
            return new CaseCheckResult('needs_review', 'provider_observation_scope_mismatch');
        }

        return $this->container->make(CaseLedger::class)->applyEvidence(
            $case,
            'provider:'.hash('sha256', $observation->bindingFingerprint.':'.$observation->evidenceId),
            function () use ($case, $observation): CaseCheckResult {
                $tenantId = (int) $case->tenant_id;
                $intent = PaymentIntent::query()->where('tenant_id', $tenantId)->lockForUpdate()->find($case->payment_intent_id);
                if ($intent === null || ! $this->matchesProviderIntent($intent, $observation)
                    || ($case->invoice_id !== null && (int) $case->invoice_id !== (int) $intent->invoice_id)
                    || ($case->order_id !== null && (int) $case->order_id !== (int) $intent->order_id)) {
                    return new CaseCheckResult('needs_review', 'provider_observation_scope_mismatch');
                }

                $payments = Payment::query()->where('tenant_id', $tenantId)->where('payment_intent_id', $intent->id)
                    ->limit(2)->lockForUpdate()->get();
                if ($payments->count() > 1) {
                    return new CaseCheckResult('needs_review', 'provider_observation_scope_mismatch');
                }

                $provider = PaymentGatewayProvider::from($intent->provider);
                $payment = $payments->first();
                if ($payment === null && $case->kind === 'hosted_attempt_unknown' && $case->payment_id === null) {
                    $payment = $this->publishVerifiedIntent($intent, $provider, $observation);
                }
                if ($payment === null || ! $this->matchesCasePayment($case, $payment) || $payment->provider !== $provider
                    || ($payment->metadata['is_test'] ?? false) !== $observation->isTest) {
                    return new CaseCheckResult('needs_review', 'provider_observation_scope_mismatch');
                }

                if ($case->payment_event_id !== null) {
                    $event = PaymentEvent::query()->where('tenant_id', $tenantId)->find($case->payment_event_id);
                    if ($event === null || (string) $event->provider_event_id !== $observation->providerTransactionId) {
                        return new CaseCheckResult('needs_review', 'provider_observation_scope_mismatch');
                    }
                }
                $status = match ($observation->status) {
                    'captured' => 'succeeded',
                    'declined' => 'failed',
                    'cancelled' => 'cancelled',
                };
                $normalized = [
                    'status' => $status,
                    'event_type' => 'payment.'.$status,
                    'amount' => $observation->amount,
                    'currency' => $observation->currency,
                    'provider_intent_id' => $observation->providerIntentId,
                    'provider_transaction_id' => $observation->providerTransactionId,
                    'is_test' => $observation->isTest,
                    'currency_id' => (int) $payment->currency_id,
                ];
                $review = $this->processWebhookStatus($payment, $status, $normalized);
                if ($review !== null) {
                    return new CaseCheckResult('needs_review', $review);
                }
                $this->resolveHostedIntentCase($payment, $normalized);

                return new CaseCheckResult('resolved', 'provider_outcome_verified');
            },
            $observation->receipt(),
        );
    }

    private function matchesCasePayment(ReconciliationCase $case, Payment $payment): bool
    {
        return (int) $case->tenant_id === (int) $payment->tenant_id
            && $case->provider === $payment->provider->value
            && ($case->payment_id === null || (int) $case->payment_id === (int) $payment->id)
            && ($case->payment_intent_id === null || (int) $case->payment_intent_id === (int) $payment->payment_intent_id)
            && ($case->invoice_id === null || (int) $case->invoice_id === (int) $payment->invoice_id)
            && ($case->currency_id === null || (int) $case->currency_id === (int) $payment->currency_id);
    }

    private function matchesProviderIntent(PaymentIntent $intent, ProviderObservation $observation): bool
    {
        $binding = $intent->metadata['provider_binding_fingerprint'] ?? null;
        if ($intent->provider !== $observation->provider || ! is_string($binding)
            || ! hash_equals($binding, $observation->bindingFingerprint)
            || ($intent->metadata['is_test'] ?? false) !== $observation->isTest
            || ! preg_match('/^\d+(?:\.\d{1,2})?$/D', $observation->amount)
            || bccomp((string) $intent->amount, $observation->amount, 2) !== 0
            || Currency::query()->whereKey($intent->currency_id)->value('code') !== $observation->currency
            || ! $observation->providerIntentId) {
            return false;
        }

        if ($intent->provider_intent_id !== null) {
            return $intent->provider_intent_id === $observation->providerIntentId;
        }

        $merchantReference = $intent->metadata['merchant_attempt_reference'] ?? null;

        return is_string($merchantReference) && $merchantReference !== '' && $merchantReference === $observation->merchantAttemptReference;
    }

    private function publishVerifiedIntent(PaymentIntent $intent, PaymentGatewayProvider $provider, ProviderObservation $observation): ?Payment
    {
        if (! in_array($intent->status, [PaymentIntentStatus::PENDING, PaymentIntentStatus::PROCESSING], true)
            || $intent->invoice_id === null
            || ! Invoice::query()->where('tenant_id', $intent->tenant_id)->whereKey($intent->invoice_id)->exists()) {
            return null;
        }

        $allocations = $intent->orderAllocations()->where('tenant_id', $intent->tenant_id)->get();
        $allocated = $allocations->reduce(fn (string $sum, PaymentIntentOrderAllocation $allocation): string => bcadd($sum, $allocation->external_amount, 2), '0.00');
        if ($allocations->isEmpty() || bccomp($allocated, (string) $intent->amount, 2) !== 0
            || PaymentIntent::query()->where('tenant_id', $intent->tenant_id)->where('provider', $provider->value)
                ->where('provider_intent_id', $observation->providerIntentId)->where('id', '!=', $intent->id)->exists()) {
            return null;
        }

        // BE-3 item 1: a recovered publication is still a publication — the
        // recovered attempt gets the same TTL as a fresh one so it cannot sit
        // PENDING forever outside the expiry sweeper's reach.
        $intent->update([
            ...($intent->provider_intent_id === null ? ['provider_intent_id' => $observation->providerIntentId] : []),
            'expires_at' => now()->addMinutes(max(1, (int) config('payment.online_attempt_ttl_minutes', 60))),
        ]);

        return Payment::query()->create([
            'tenant_id' => $intent->tenant_id,
            'invoice_id' => $intent->invoice_id,
            'payment_intent_id' => $intent->id,
            'provider' => $provider,
            'amount' => $intent->amount,
            'currency_id' => $intent->currency_id,
            'status' => PaymentStatus::PENDING,
            'metadata' => ['has_order_allocations' => true, 'recovered_publication' => true, 'is_test' => $observation->isTest],
        ]);
    }

    // ------------------------------------------------------------------
    // BE-3: provider inquiry, expiry, buyer polling, orphan replay
    // ------------------------------------------------------------------

    private function inquiryLimit(): int
    {
        return min(255, max(1, (int) config('payment.expiry_inquiry_max_attempts', 10)));
    }

    public function expireStalePayments(int $tenantId): void
    {
        Payment::query()->where('tenant_id', $tenantId)
            ->where('status', PaymentStatusCode::PENDING->value)
            ->where('inquiry_attempts', '<', $this->inquiryLimit())
            ->whereHas('paymentIntent', fn ($query) => $query
                ->where('tenant_id', $tenantId)
                ->whereNotNull('expires_at')
                ->where('expires_at', '<=', now()))
            ->orderBy('id')
            ->limit(50)
            ->pluck('id')
            ->each(fn ($paymentId) => $this->expireOnePaymentSafely($tenantId, (int) $paymentId));
    }

    public function inquirePayment(int $paymentId): ?array
    {
        $payment = Payment::query()->find($paymentId);
        if ($payment === null || $payment->paymentIntent?->provider_intent_id === null
            || ($payment->metadata['is_test'] ?? false) === true) {
            return null;
        }

        $gateway = $this->gatewayRepository->findByProvider((int) $payment->tenant_id, $payment->provider);
        if ($gateway === null || ($payment->paymentIntent->metadata['provider_binding_fingerprint'] ?? null) !== ProviderBinding::fingerprint($gateway)) {
            return null;
        }

        try {
            $driver = $this->resolveDriver($payment->provider);
            $transaction = $driver->lookupTransaction(
                $gateway,
                (string) $payment->paymentIntent?->provider_intent_id,
                $payment->provider_transaction_id,
            );
        } catch (\Throwable) {
            // An inquiry failure is "unknown", never "failed".
            return null;
        }

        if (! PaymobGateway::isTransactionShape($transaction)) {
            return null;
        }

        $normalized = $this->normalizeProviderEvent($payment->provider, $this->resolveDriver($payment->provider), ['obj' => $transaction]);
        $intent = $payment->paymentIntent;
        if (! $intent || $intent->provider_intent_id === null
            || ($normalized['provider_intent_id'] ?? null) !== $intent->provider_intent_id
            || ! $this->matchesObservedAmount($payment, (string) $payment->amount, $normalized)
            || ($payment->provider_transaction_id !== null && $payment->provider_transaction_id !== $normalized['provider_transaction_id'])
            || $this->isRefundWebhookEvent($normalized, $normalized['status'])) {
            return null;
        }

        return ($normalized['status'] ?? null) === 'unknown' ? null : $normalized;
    }

    private function expireOnePaymentSafely(int $tenantId, int $paymentId): void
    {
        // Phase 1 — provider I/O OUTSIDE the transaction: the inquiry is an
        // external HTTP call and must never hold the tenant row lock.
        $normalized = $this->inquirePayment($paymentId);

        try {
            DB::transaction(function () use ($tenantId, $paymentId, $normalized): void {
                DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first();
                $payment = Payment::query()->where('tenant_id', $tenantId)->lockForUpdate()->find($paymentId);
                $intent = $payment?->paymentIntent()->lockForUpdate()->first();
                if ($payment === null || $intent === null
                    || $payment->status !== PaymentStatus::PENDING
                    || (int) $payment->inquiry_attempts >= $this->inquiryLimit()
                    || $intent->expires_at === null || $intent->expires_at->gt(now())) {
                    return;
                }

                if ($normalized !== null && $normalized['status'] === 'succeeded') {
                    // Paid → the exact webhook success path (idempotent); the
                    // PaymentSucceeded listeners finalise the invoice.
                    $this->recordInquiryEvent($payment, $normalized);
                    $review = $this->processWebhookStatus($payment, 'succeeded', $normalized);
                    if ($review !== null) {
                        $this->container->make(PaymentReconciliationCheck::class)->recordUnpublishedIntent(
                            $intent, 'expired_attempt_'.$review,
                        );
                    }

                    return;
                }

                if ($normalized !== null && in_array($normalized['status'], ['failed', 'cancelled'], true)) {
                    // Apply the same verified decline policy as a webhook. Releasing
                    // holds on an invoice still eligible for payment is unsafe.
                    $this->recordInquiryEvent($payment, $normalized);
                    $this->processWebhookStatus($payment, $normalized['status'], $normalized);

                    return;
                }

                // Unknown — leave the payment alone and count the attempt.
                $attempts = (int) $payment->inquiry_attempts + 1;
                $payment->forceFill(['inquiry_attempts' => $attempts, 'last_inquiry_at' => now()])->save();
                if ($attempts >= $this->inquiryLimit()) {
                    // BE-1 pattern: at the cap the sweeper stops retrying and
                    // dead-letters the attempt to the reconciliation desk
                    // (whose check now runs the same evidence inquiry).
                    $this->container->make(CaseLedger::class)->open(
                        'payment', $tenantId, 'hosted_attempt_unknown', 'intent:'.$intent->id,
                        [
                            'payment_id' => (int) $payment->id,
                            'payment_intent_id' => (int) $intent->id,
                            'invoice_id' => $payment->invoice_id,
                            'provider' => $payment->provider->value,
                            'amount' => (string) $payment->amount,
                            'currency_id' => (int) $payment->currency_id,
                        ],
                        'expired_attempt_inquiry_unknown',
                    );
                }
            }, 3);
        } catch (\Throwable $error) {
            Log::warning('Payment expiry deferred.', [
                'tenant_id' => $tenantId, 'payment_id' => $paymentId, 'error_type' => $error::class,
            ]);
        }
    }

    /** Audit trail for an inquiry-driven transition (no webhook exists). */
    private function recordInquiryEvent(Payment $payment, array $normalized): void
    {
        $this->createEventIdempotently([
            'tenant_id' => (int) $payment->tenant_id,
            'provider' => $payment->provider->value,
            'event_type' => (string) ($normalized['event_type'] ?? 'payment.inquiry'),
            'provider_event_id' => 'inquiry:'.$payment->id.':'.($normalized['provider_event_id'] ?? 'unknown'),
            'payload' => ['obj' => $normalized, 'source' => 'provider_inquiry'],
            'processed' => true,
            'processed_at' => now(),
            'idempotency_key' => 'inquiry:'.$payment->id.':'.($normalized['provider_event_id'] ?? 'unknown'),
        ]);
    }

    public function invoicePaymentStatus(int $invoiceId, int $tenantId, int $userId): array
    {
        $invoice = $this->customerInvoice($invoiceId, $tenantId, $userId);

        $latestPendingOnline = $invoice->payments()->where('tenant_id', $tenantId)
            ->where('provider', PaymentGatewayProvider::PAYMOB->value)
            ->where('status', PaymentStatusCode::PENDING->value)
            ->orderByDesc('id')->first();

        // Buyers poll aggressively after returning from the hosted checkout.
        // If the webhook has not landed yet, one provider inquiry per 30s
        // window per payment. Keep the receipt for the full window even
        // when the inquiry completes immediately or fails.
        if ($latestPendingOnline !== null
            && (int) $latestPendingOnline->inquiry_attempts < $this->inquiryLimit()
            && $latestPendingOnline->created_at !== null
            && $latestPendingOnline->created_at->lt(now()->subSeconds(30))
            && Cache::add("payment:inquiry:{$tenantId}:{$latestPendingOnline->id}", true, 30)) {
            $normalized = $this->inquirePayment((int) $latestPendingOnline->id);
            if ($normalized !== null) {
                DB::transaction(function () use ($tenantId, $latestPendingOnline, $normalized): void {
                    DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first();
                    $payment = Payment::query()->where('tenant_id', $tenantId)
                        ->lockForUpdate()->find($latestPendingOnline->id);
                    if ($payment === null || $payment->status !== PaymentStatus::PENDING) {
                        return;
                    }
                    $this->recordInquiryEvent($payment, $normalized);
                    $this->processWebhookStatus($payment, $normalized['status'], $normalized);
                }, 3);
            }
        }

        $invoice = $this->customerInvoice($invoiceId, $tenantId, $userId);
        [$action, $latestPayment, $state] = $this->paymentSnapshot($invoice);
        // A retry is only offerable when NO attempt is open: while a payment
        // is PENDING (requires_action) or awaiting confirmation the server
        // refuses a second initiation, so advertising a retry there would
        // only produce an error on click.
        $canRetry = $action['state'] === 'ready';

        $retryDeadline = $canRetry ? $this->retryDeadline($invoice)?->toIso8601String() : null;

        return [
            'invoice_id' => (int) $invoice->id,
            'invoice_status' => $invoice->status->value,
            'invoice_number' => $invoice->invoice_number,
            'payment_status' => $action['state'] === 'reconciling' ? $state : $latestPayment?->status?->value,
            'amount_due' => bcadd((string) ($invoice->amount_due ?? '0'), '0', 2),
            'currency_code' => $invoice->currency?->code,
            'can_retry' => $canRetry,
            'retry_deadline' => $retryDeadline,
        ];
    }

    public function replayUnmatchedEvent(int $eventId, ?int $tenantId): array
    {
        $event = PaymentEvent::query()->findOr($eventId, fn () => abort(404, __('payment::app.payment-proof.unavailable')));
        // Only unmatched (orphan) events are replayable, and a tenant may
        // never touch an event that already belongs to a payment scope.
        if ($event->tenant_id !== null || ! str_starts_with((string) $event->idempotency_key, 'orphan:')) {
            abort(404);
        }

        $providerEnum = PaymentGatewayProvider::tryFrom((string) $event->provider);
        if ($providerEnum === null) {
            abort(404);
        }

        $normalized = $this->normalizeProviderEvent(
            $providerEnum, $this->resolveDriver($providerEnum), $event->payload ?? [],
        );
        $payment = $this->resolvePaymentFromWebhook((string) $event->provider, $normalized);

        if ($payment === null) {
            // Still unresolved — admin sees the outcome, a tenant gets 404
            // (unresolved events are admin-only).
            if ($tenantId !== null) {
                abort(404);
            }

            return ['matched' => false, 'payment_id' => null, 'dispatched' => false, 'event_id' => (int) $event->id];
        }

        if ($tenantId !== null && (int) $payment->tenant_id !== $tenantId) {
            // A tenant can only replay events resolving to its own payments.
            abort(404);
        }

        // The quarantined payload was never authenticated. A later match is a
        // lookup hint only. Use independent, bound provider evidence instead.
        $observation = $this->inquirePayment((int) $payment->id);
        if ($observation === null || $observation['provider_transaction_id'] !== $normalized['provider_transaction_id']) {
            return ['matched' => true, 'payment_id' => (int) $payment->id, 'dispatched' => false, 'event_id' => (int) $event->id];
        }
        $dispatched = DB::transaction(function () use ($event, $payment, $observation): bool {
            DB::table('tenants')->where('id', $payment->tenant_id)->lockForUpdate()->first();
            $locked = PaymentEvent::query()->lockForUpdate()->find($event->id);
            if ($locked === null || $locked->tenant_id !== null) {
                return false;
            }
            $current = Payment::query()->where('tenant_id', $payment->tenant_id)->lockForUpdate()->findOrFail($payment->id);
            if ($current->status !== PaymentStatus::PENDING || $current->payment_intent_id !== $payment->payment_intent_id
                || $this->processWebhookStatus($current, $observation['status'], $observation) !== null) {
                return false;
            }
            $this->recordInquiryEvent($current, $observation);
            $locked->forceFill([
                'tenant_id' => (int) $payment->tenant_id,
                'processed' => true,
                'processed_at' => now(),
                'payload' => [...($locked->payload ?? []), '_cartjoin_replayed_at' => now()->toISOString()],
            ])->save();

            return true;
        }, 3);

        return [
            'matched' => true,
            'payment_id' => (int) $payment->id,
            'dispatched' => $dispatched,
            'event_id' => (int) $event->id,
        ];
    }

    /** Resolved tenant storefront origin, or null when the module/origin is unavailable. */
    private function storefrontPaymentReturnUrl(Invoice $invoice): ?string
    {
        $contracts = 'Modules\\Storefront\\App\\Contracts\\DiscoveryServiceInterface';
        if (! interface_exists($contracts) || ! $this->container->bound($contracts)) {
            return null;
        }

        try {
            $origin = $this->container->make($contracts)->storefrontOrigin((int) $invoice->tenant_id);
        } catch (\Throwable) {
            return null;
        }

        return is_string($origin) && $origin !== ''
            ? rtrim($origin, '/').'/checkout/payment-return?invoice='.(int) $invoice->id
            : null;
    }

    /**
     * Preserve only the transaction fields needed to repeat normalization.
     * Do not store billing or card details, tokens or signature material.
     * Processor IDs may legitimately be long numbers. Masking them breaks
     * verification of delayed events against their original fingerprint.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function redactProviderPayload(array $payload): array
    {
        $transaction = array_intersect_key($payload['obj'] ?? [], array_flip([
            'id', 'amount_cents', 'currency', 'success', 'pending', 'is_auth', 'is_capture',
            'is_void', 'is_voided', 'is_refund', 'is_refunded', 'has_parent_transaction',
        ]));
        $transaction = array_filter($transaction, 'is_scalar');
        $orderId = data_get($payload, 'obj.order.id');
        if (is_scalar($orderId)) {
            $transaction['order'] = ['id' => $orderId];
        }

        return ['obj' => $transaction];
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

        if ($status === OrderPaymentStatus::PAID) {
            $extra['settlement_requested_at'] = now();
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

        // BE-3 item 3: the buyer is redirected back to the tenant's own
        // storefront after the hosted checkout. The URL also travels in the
        // intent/payment metadata so the polling endpoint and the
        // payment-action payload can point the browser at it regardless of
        // what the provider does with it.
        $returnUrl = $this->storefrontPaymentReturnUrl($invoice);

        $payload = [
            'amount' => $externalPaymentDue,
            'currency' => $this->resolveInvoiceCurrencyCode($invoice),
            'order_reference' => $intent->metadata['merchant_attempt_reference'],
            'apple_pay' => $applePay,
            'shipping_data' => $this->extractInvoiceShippingData($invoice),
            'billing_data' => $this->extractInvoiceBillingData($invoice),
            ...($returnUrl !== null ? ['return_url' => $returnUrl] : []),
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
            $this->retainUnpublishedIntent($intent, null);

            throw $error;
        }

        // Expiry hides the hosted action. Only confirmed provider evidence
        // can settle the payment or let the buyer retry a decline.
        $expiresAt = now()->addMinutes(max(1, (int) config('payment.online_attempt_ttl_minutes', 60)));

        try {
            return DB::transaction(function () use ($invoice, $gateway, $intent, $result, $merchant, $externalPaymentDue, $expiresAt, $returnUrl): PaymentInitiationResult {
                $this->lockPayableInvoice($invoice, $externalPaymentDue);
                $this->assertPhysicalTermsMutable($invoice);
                // Update intent with the provider-side reference.
                $this->intentRepository->update([
                    'provider_intent_id' => $result['provider_intent_id'],
                    'metadata' => [
                        ...($intent->metadata ?? []), ...($merchant ? ['hosted_merchant' => $merchant] : []),
                        'is_test' => ($result['is_test'] ?? false) === true,
                        ...($returnUrl !== null ? ['return_url' => $returnUrl] : []),
                    ],
                    'client_secret_reference' => $result['client_secret_reference'],
                    'status' => PaymentIntentStatus::REQUIRES_ACTION,
                    'expires_at' => $expiresAt,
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
                        ...($returnUrl !== null ? ['return_url' => $returnUrl] : []),
                    ],
                ]);

                // Every child order mirrors the invoice's pending payment status.
                $this->mirrorOrderPaymentStatus($payment, OrderPaymentStatus::PENDING);

                return new PaymentInitiationResult(
                    status: 'requires_action',
                    redirectUrl: $result['redirect_url'],
                    gatewayReference: $result['provider_intent_id'],
                    isTest: ($result['is_test'] ?? false) === true,
                    paymentId: (int) $payment->id,
                );
            }, 3);
        } catch (\Throwable $error) {
            // An online intent may exist remotely, but no redirect/payment row is
            // published. Preserve its reference for reconciliation, never pretend
            // the provider cancelled it or that a payment was collected.
            $this->retainUnpublishedIntent($intent, $result);
            throw $error;
        }

    }

    private function retainUnpublishedIntent(PaymentIntent $intent, ?array $result): void
    {
        DB::transaction(function () use ($intent, $result): void {
            DB::table('tenants')->where('id', $intent->tenant_id)->lockForUpdate()->first();
            $locked = PaymentIntent::query()->where('tenant_id', $intent->tenant_id)->lockForUpdate()->findOrFail($intent->id);
            if (! in_array($locked->status, [PaymentIntentStatus::PENDING, PaymentIntentStatus::PROCESSING], true)
                || Payment::query()->where('tenant_id', $intent->tenant_id)->where('payment_intent_id', $intent->id)->exists()) {
                return;
            }
            $locked->update([
                'provider_intent_id' => $result['provider_intent_id'] ?? $locked->provider_intent_id,
                'client_secret_reference' => $result['client_secret_reference'] ?? $locked->client_secret_reference,
                'status' => PaymentIntentStatus::PROCESSING,
                'metadata' => [
                    ...($locked->metadata ?? []),
                    'requires_reconciliation' => true,
                    'is_test' => ($result['is_test'] ?? $locked->metadata['is_test'] ?? false) === true,
                ],
            ]);
            $this->container->make(PaymentReconciliationCheck::class)->recordUnpublishedIntent(
                $locked,
                $result === null ? 'hosted_submission_unknown' : 'hosted_publication_incomplete',
            );
        }, 3);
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
    protected function initiateZeroTotalForInvoice(Invoice $invoice, ?int $retryAfter): PaymentInitiationResult
    {
        DB::transaction(function () use ($invoice, $retryAfter): void {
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

            // BE-2 item 1, settlement path #3: a zero-total checkout finalises
            // its DRAFT (number + identity) before the system_credit
            // settlement row is created.
            $this->settleInvoiceAmounts((int) $locked->tenant_id, (int) $locked->id, finalizeDraft: true);

            $intent = $this->createAllocatedIntent($locked, PaymentGatewayProvider::SYSTEM_CREDIT, '0.00', retryAfter: $retryAfter);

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

            app(WebhookPublicationInterface::class)->publishAfterCommit(new PaymentSucceeded($payment->fresh()));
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

        return Invoice::query()->where('tenant_id', $invoice->tenant_id)
            ->where('user_id', $invoice->user_id)->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
    }

    /**
     * BE-2 items 1 + 2: shared settlement hook for the manual (approve) and
     * zero-total (system_credit) paths.
     *
     * `finalizeDraft` finalises the numberless DRAFT into a numbered ISSUED
     * document (idempotent); `recalculateAmounts` then recomputes
     * `amount_paid` / `amount_credited` / `amount_due` from the payment and
     * credit-note ledgers under this same tenant + invoice lock, so the
     * queued mark-paid listener always decides on fresh amounts.
     *
     * Cross-module reach goes through the container (Payment never
     * type-imports Invoice's concrete service in its constructor), and
     * silently degrades when the Invoice module is absent.
     */
    private function settleInvoiceAmounts(int $tenantId, int $invoiceId, bool $finalizeDraft = false): void
    {
        $contracts = 'Modules\\Invoice\\App\\Contracts\\InvoiceServiceInterface';
        if (! interface_exists($contracts) || ! $this->container->bound($contracts)) {
            return;
        }

        $invoice = Invoice::query()
            ->where('tenant_id', $tenantId)->whereKey($invoiceId)->first();
        if ($invoice === null) {
            return;
        }

        $invoices = $this->container->make($contracts);
        if ($finalizeDraft) {
            $invoices->finalize($invoice);
        }
        $invoices->recalculateAmounts($invoice);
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

        if (($normalized['event_type'] ?? null) === 'payment.authorized') {
            return 'provider_authorization_only';
        }

        if (in_array($status, ['failed', 'cancelled'], true)
            && in_array($payment->status, [PaymentStatus::FAILED, PaymentStatus::EXPIRED], true)) {
            // A failed transaction can later be reported as voided or vice
            // versa. Both observations describe the same failed attempt.
            return null;
        }

        if ($status === 'succeeded' && $this->isTerminal($payment->status) && $payment->provider_transaction_id !== null
            && ! empty($normalized['provider_transaction_id'])
            && (string) $normalized['provider_transaction_id'] !== (string) $payment->provider_transaction_id) {
            return 'duplicate_payment_capture';
        }

        if (in_array($status, ['succeeded', 'failed', 'cancelled'], true) && ($payment->metadata['has_order_allocations'] ?? false) === true) {
            $allocations = $payment->frozenOrderAllocations() ?? collect();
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

                return $status === 'succeeded' ? 'capture_terms_unverified' : 'decline_terms_unverified';
            }
            if ($status === 'succeeded' && $payment->invoice_id !== null && Payment::query()->where('tenant_id', $payment->tenant_id)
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
    protected function routeRefundWebhook(
        Payment $payment,
        string $status,
        array $normalized,
        bool $requireDispatchBinding = false,
        ?int $expectedRefundId = null,
    ): bool {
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

        $eventType = (string) ($normalized['event_type'] ?? '');
        $failed = $status === 'failed'
            || $eventType === 'refund.failed'
            || str_ends_with($eventType, '.failed');

        // BE-4: a "failed" webhook can precede the provider actually moving
        // the money. When the FAILED leg was NOT replaced, a later success
        // for the same provider reference is adopted (FAILED → SUCCEEDED);
        // a replaced leg stays a reconciliation conflict.
        $lateFailedSuccess = null;
        $refund = $refundService->findPendingByPayment((int) $payment->tenant_id, (int) $payment->id, $providerRefundId);
        if ($refund === null && ! $failed) {
            $lateFailedSuccess = $refundService->findLateSuccessCandidate((int) $payment->tenant_id, (int) $payment->id, $providerRefundId);
            $refund = $lateFailedSuccess;
        }
        $originalIntentId = $payment->paymentIntent?->provider_intent_id;
        if ($refund === null || (int) $refund->tenant_id !== (int) $payment->tenant_id
            || ($expectedRefundId !== null && (int) $refund->id !== $expectedRefundId)
            || ($requireDispatchBinding && ($refund->dispatch_started_at === null || $refund->dispatch_binding_fingerprint === null))
            || ($refund->dispatch_binding_fingerprint !== null
                && (! is_string($normalized['_binding_fingerprint'] ?? null)
                    || ! hash_equals($refund->dispatch_binding_fingerprint, $normalized['_binding_fingerprint'])
                    || ($originalIntentId !== null && ($normalized['provider_intent_id'] ?? null) !== $originalIntentId)))
            || (int) $refund->currency_id !== (int) $payment->currency_id
            || ! $this->matchesObservedAmount($payment, (string) $refund->amount, $normalized)) {
            return false;
        }

        if ($failed) {
            $test = ($payment->metadata['is_test'] ?? false) === true && ($normalized['is_test'] ?? false) === true;
            $refundService->markFailed(
                $refund,
                $test ? __('payment::app.test.refund-failure-reason') : 'Gateway reported refund failure.',
            );
        } elseif ($lateFailedSuccess !== null) {
            $refundService->markSucceededFromFailed($refund, $providerRefundId);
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
        $capturedCancelledLegs = [];
        if ($allocations !== null) {
            $amounts = $allocations->keyBy('order_id');
            foreach ($payment->affectedOrders() as $order) {
                if ($order->status->value === 'cancelled') {
                    $this->container->make(OrderServiceInterface::class)
                        ->recordLateCancellationCapture($order, $amounts->get($order->id)->external_amount);
                    $capturedCancelledLegs[(int) $order->id] = (string) $amounts->get($order->id)->external_amount;
                }
            }
        }

        // BE-3 item 2: the capture landed on orders the retry window had
        // already cancelled. The orders are NOT resurrected (the mirror above
        // skips cancelled rows); the capture is recorded, a
        // captured_after_cancellation case documents it (reused when one is
        // already open), and the automatic full refund of the capture —
        // gateway refund to the original method, deterministic idempotency
        // key from the provider transaction id — runs after commit.
        if ($capturedCancelledLegs !== []) {
            $this->container->make(CaseLedger::class)->open(
                'payment', (int) $payment->tenant_id, 'captured_after_cancellation', 'payment:'.$payment->id,
                $this->reconciliationPaymentSources($payment),
                'provider_captured_after_cancellation',
            );
            DB::afterCommit(fn () => RefundCapturedAfterCancellationJob::dispatch(
                (int) $payment->tenant_id,
                (int) $payment->id,
                $capturedCancelledLegs,
                (string) ($normalized['provider_transaction_id'] ?? $payment->provider_transaction_id ?? ''),
            ));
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
        app(WebhookPublicationInterface::class)->publishAfterCommit(new PaymentSucceeded($payment->fresh()));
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

        $this->container->make(PaymentDeclineRecovery::class)->record($payment);
        app(WebhookPublicationInterface::class)->publishAfterCommit(new PaymentFailed($payment->fresh(), 'Webhook reported payment failed.'));
    }

    protected function transitionToCancelled(Payment $payment): void
    {
        if ($this->isTerminal($payment->status)) {
            // BE-3 item 4: a provider-side void of an already-captured
            // payment must not vanish into a log line — the platform ledger
            // still says PAID while the provider has unwound the money. Open
            // a void_after_capture case (reused when one exists) instead.
            if ($payment->status === PaymentStatus::PAID
                && ($payment->metadata['provider_void_recorded'] ?? false) !== true) {
                $payment->update(['metadata' => [...($payment->metadata ?? []), 'provider_void_recorded' => true]]);
                $this->container->make(CaseLedger::class)->open(
                    'payment', (int) $payment->tenant_id, 'void_after_capture', 'payment:'.$payment->id,
                    $this->reconciliationPaymentSources($payment),
                    'provider_voided_captured_payment',
                );
            }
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

        $this->container->make(PaymentDeclineRecovery::class)->record($payment);
        app(WebhookPublicationInterface::class)->publishAfterCommit(new PaymentFailed($payment->fresh(), 'Payment cancelled by provider.'));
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
     *
     * BE-2 items 2 + 3 + 6:
     *  - A FINALISED (numbered) invoice is a frozen legal document: its
     *    payable basis is `grand_total − amount_credited` — never the live
     *    order sums, which shrink the moment an order is cancelled while the
     *    cancellation credit note is still in flight.
     *  - A numberless DRAFT keeps the live-order basis: the header re-prices
     *    itself when an order is lost (repriceDraftForLostOrder).
     *  - Tenders are always the LIVE orders' own frozen legs (wallet, gift
     *    card and loyalty). Loyalty only counts for orders frozen on
     *    pricing_snapshot_version >= 4, where it is a separate tender column;
     *    on v3 orders it is already netted inside `grand_total`.
     */
    protected function invoiceExternalPaymentDue(Invoice $invoice): string
    {
        $finalized = $invoice->invoice_number !== null;

        if ($finalized) {
            $basis = bcsub((string) $invoice->grand_total, (string) ($invoice->amount_credited ?? '0'), 2);
        }

        // Computed from the LIVE child orders: a child order cancelled
        // before payment (draft invoice) must not be charged, and its
        // tenders were released with it. Publication rechecks the aggregate
        // under lock before using the previously quoted payable.
        $live = Order::query()
            ->where('invoice_id', $invoice->id)
            ->where('tenant_id', $invoice->tenant_id)
            ->where('status', '!=', OrderStatusCode::CANCELLED->value)
            ->selectRaw('COALESCE(SUM(gift_card_total), 0) AS gift_card_total, COALESCE(SUM(wallet_total), 0) AS wallet_total,
                COALESCE(SUM(CASE WHEN pricing_snapshot_version >= 4 THEN COALESCE(loyalty_discount_total, 0) ELSE 0 END), 0) AS loyalty_total')
            ->first();

        if (! $finalized) {
            $basis = Order::query()
                ->where('invoice_id', $invoice->id)
                ->where('tenant_id', $invoice->tenant_id)
                ->where('status', '!=', OrderStatusCode::CANCELLED->value)
                ->selectRaw('COALESCE(SUM(grand_total), 0) AS grand_total')
                ->value('grand_total') ?? '0';
        }

        $tendersApplied = bcadd(bcadd((string) ($live?->gift_card_total ?? '0'), (string) ($live?->wallet_total ?? '0'), 2), (string) ($live?->loyalty_total ?? '0'), 2);

        $due = bcsub((string) $basis, $tendersApplied, 2);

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
