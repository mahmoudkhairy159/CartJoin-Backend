<?php

declare(strict_types=1);

namespace Modules\Payment\App\Services;

use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Order\App\Contracts\PaymentInitiatorInterface;
use Modules\Order\App\DTOs\PaymentInitiationResult;
use Modules\Order\App\Enums\PaymentStatus as OrderPaymentStatus;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Contracts\PaymentGatewayInterface;
use Modules\Payment\App\Contracts\PaymentServiceInterface;
use Modules\Payment\App\Enums\GatewayKind;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentIntentStatus;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Events\ManualCaptureRejected;
use Modules\Payment\App\Events\PaymentFailed;
use Modules\Payment\App\Events\PaymentSucceeded;
use Modules\Payment\App\Exceptions\CurrencyMismatchException;
use Modules\Payment\App\Jobs\ProcessPaymentWebhookJob;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentGateway;

class PaymentService extends BaseService implements PaymentInitiatorInterface, PaymentServiceInterface
{
    public function __construct(
        protected readonly PaymentRepository $paymentRepository,
        protected readonly PaymentGatewayRepository $gatewayRepository,
        protected readonly PaymentIntentRepository $intentRepository,
        protected readonly PaymentEventRepository $eventRepository,
        protected readonly Container $container,
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->paymentRepository;
    }

    // ------------------------------------------------------------------
    // PaymentServiceInterface
    // ------------------------------------------------------------------

    public function initiate(Order $order): PaymentInitiationResult
    {
        // Zero-total shortcut — settle immediately via system_credit.
        if (bccomp((string) $order->grand_total, '0.00', 2) === 0) {
            return $this->initiateZeroTotal($order);
        }

        $tenantId = (int) $order->tenant_id;
        $gateways = $this->gatewayRepository->getActive($tenantId);

        if ($gateways->isEmpty()) {
            throw new \RuntimeException('No active payment gateway configured for this tenant.');
        }

        // For now, use the first active gateway. In a future iteration,
        // the checkout payload may specify the desired gateway.
        $gateway = $gateways->first();
        $driver = $this->resolveDriver($gateway->provider);
        $capabilities = $driver->capabilities();

        // Validate the order's currency is accepted by the gateway before
        // any provider call. An empty whitelist means "accepts any currency".
        $supported = $driver->supportedCurrencies();
        if ($supported !== []) {
            $currencyCode = $this->resolveCurrencyCode($order);
            if (! in_array($currencyCode, $supported, true)) {
                throw CurrencyMismatchException::forGateway(
                    $currencyCode,
                    $gateway->provider->value,
                    $supported,
                );
            }
        }

        // Create the payment intent record.
        $intent = $this->intentRepository->create([
            'tenant_id' => $tenantId,
            'order_id' => $order->id,
            'provider' => $gateway->provider,
            'amount' => $order->grand_total,
            'currency_id' => $order->currency_id,
            'status' => PaymentIntentStatus::PENDING,
        ]);

        // Branch on capabilities()->kind — never provider-name strings.
        if ($capabilities->kind === GatewayKind::ONLINE) {
            return $this->initiateOnline($order, $gateway, $driver, $intent);
        }

        // Manual gateway (COD / Bank Transfer)
        return $this->initiateManual($order, $gateway, $driver, $intent);
    }

    public function getActiveMethods(int $tenantId): Collection
    {
        return $this->gatewayRepository->getActive($tenantId);
    }

    public function handleWebhook(string $provider, array $payload, string $rawBody): void
    {
        // Reconstruct a Request-like object for signature verification.
        $request = Request::create('/', 'POST', [], [], [], [], json_encode($payload));
        $request->headers->set('Content-Type', 'application/json');

        // Resolve the driver by provider name.
        $providerEnum = PaymentGatewayProvider::from($provider);
        $driver = $this->resolveDriver($providerEnum);

        // Verify HMAC signature (only for online gateways).
        if (! $driver->verifyWebhookSignature($request, $rawBody)) {
            Log::warning('Payment webhook signature verification failed.', [
                'provider' => $provider,
            ]);

            return;
        }

        // Normalize the webhook payload.
        $normalized = $driver->handleWebhook($payload);

        if (empty($normalized['event_type']) || empty($normalized['provider_event_id'])) {
            Log::warning('Payment webhook returned empty normalized data.', [
                'provider' => $provider,
            ]);

            return;
        }

        // Build the idempotency key: "{provider}:{provider_event_id}"
        $idempotencyKey = "{$provider}:{$normalized['provider_event_id']}";

        // Idempotency: skip if already processed.
        $existing = $this->eventRepository->findByIdempotencyKey($idempotencyKey);
        if ($existing) {
            Log::info('Payment webhook already processed (idempotent).', [
                'idempotency_key' => $idempotencyKey,
            ]);

            return;
        }

        // Resolve the payment or intent from the provider-side reference.
        // Tenant resolution comes from the matched row, never from the payload.
        $payment = null;

        if (! empty($normalized['provider_transaction_id'])) {
            $payment = $this->paymentRepository->findByProviderTransactionId(
                $provider,
                $normalized['provider_transaction_id'],
            );
        }

        if (! $payment && ! empty($normalized['provider_intent_id'])) {
            $intent = $this->intentRepository->findByProviderIntentId(
                $provider,
                $normalized['provider_intent_id'],
            );

            if ($intent) {
                $payment = Payment::where('payment_intent_id', $intent->id)->first();
            }
        }

        if (! $payment) {
            Log::warning('Payment webhook: no matching payment/intent found.', [
                'provider_event_id' => $normalized['provider_event_id'],
            ]);

            // Still record the event for audit.
            $this->eventRepository->create([
                'tenant_id' => 0,
                'provider' => $provider,
                'event_type' => $normalized['event_type'],
                'provider_event_id' => $normalized['provider_event_id'],
                'payload' => $payload,
                'processed' => false,
                'idempotency_key' => $idempotencyKey,
            ]);

            return;
        }

        // Record the event (before processing — on failure it stays processed=false).
        $event = $this->eventRepository->create([
            'tenant_id' => (int) $payment->tenant_id,
            'provider' => $provider,
            'event_type' => $normalized['event_type'],
            'provider_event_id' => $normalized['provider_event_id'],
            'payload' => $payload,
            'processed' => false,
            'idempotency_key' => $idempotencyKey,
        ]);

        // Dispatch the async state transition on the critical queue.
        // The controller returns 200 immediately; the job marks the event
        // processed on success and fires PaymentSucceeded/Failed domain events.
        ProcessPaymentWebhookJob::dispatch($event->id, $payment->id, $normalized);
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

        $path = $file->store('payment-proofs', 'private');

        $this->paymentRepository->update([
            'proof_path' => $path,
            'status' => PaymentStatus::PENDING_APPROVAL,
        ], $paymentId);

        return $payment->fresh();
    }

    public function approveManualCapture(int $paymentId, string $actorType, int $actorId): Payment
    {
        return DB::transaction(function () use ($paymentId, $actorType, $actorId): Payment {
            $payment = $this->paymentRepository->findByIdGlobal($paymentId);

            // Reject online gateways — manual capture only applies to manual gateways.
            $providerEnum = PaymentGatewayProvider::from($payment->provider);
            $driver = $this->resolveDriver($providerEnum);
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

            $this->paymentRepository->update([
                'status' => PaymentStatus::PAID,
                'paid_at' => now(),
                'confirmed_by_id' => $actorId,
                'confirmed_by_type' => $actorType,
            ], $paymentId);

            // Update the order's payment status.
            $order = $payment->order;
            if ($order) {
                $order->update([
                    'payment_status' => OrderPaymentStatus::PAID,
                    'paid_at' => now(),
                ]);
            }

            $paid = $payment->fresh();

            // Fire domain event through the same path as an online capture so
            // downstream listeners (order confirmation, inventory capture) run.
            PaymentSucceeded::dispatch($paid);

            return $paid;
        });
    }

    public function rejectManualCapture(int $paymentId, string $reason, string $actorType, int $actorId): Payment
    {
        return DB::transaction(function () use ($paymentId, $reason): Payment {
            $payment = $this->paymentRepository->findByIdGlobal($paymentId);

            // Reject online gateways — manual rejection only applies to manual gateways.
            $providerEnum = PaymentGatewayProvider::from($payment->provider);
            $driver = $this->resolveDriver($providerEnum);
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
            $this->paymentRepository->update([
                'status' => PaymentStatus::AWAITING_CONFIRMATION,
                'proof_path' => null,
                'confirmed_by_id' => null,
                'confirmed_by_type' => null,
                'metadata->rejection_reason' => $reason,
            ], $paymentId);

            // Revert the order's payment status to awaiting_confirmation.
            $order = $payment->order;
            if ($order) {
                $order->update([
                    'payment_status' => OrderPaymentStatus::AWAITING_CONFIRMATION,
                ]);
            }

            $rejected = $payment->fresh();

            ManualCaptureRejected::dispatch($rejected, $reason);

            return $rejected;
        });
    }

    public function ensureZeroTotalSettlement(Order $order): void
    {
        if (bccomp((string) $order->grand_total, '0.00', 2) !== 0) {
            return;
        }

        // Idempotency: skip if already settled.
        $existing = Payment::where('order_id', $order->id)
            ->where('provider', PaymentGatewayProvider::SYSTEM_CREDIT)
            ->exists();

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
    }

    public function listPayments(int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return $this->paymentRepository->list($tenantId, $filters, $perPage);
    }

    public function getPayment(int $paymentId, int $tenantId): Payment
    {
        return $this->paymentRepository->findById($paymentId, $tenantId);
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
        $payment = $this->paymentRepository->findByIdGlobal($paymentId);

        $this->processWebhookStatus($payment, $normalized['status'], $normalized);

        $this->eventRepository->markProcessed($eventId);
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
     * Initiate payment through an online gateway (Paymob, Stripe, …).
     */
    protected function initiateOnline(
        Order $order,
        PaymentGateway $gateway,
        PaymentGatewayInterface $driver,
        PaymentIntent $intent,
    ): PaymentInitiationResult {
        $payload = [
            'amount' => $order->grand_total,
            'currency' => $this->resolveCurrencyCode($order),
            'order_reference' => $order->order_number,
            'shipping_data' => $this->extractShippingData($order),
            'billing_data' => $this->extractBillingData($order),
        ];

        $result = $driver->createIntent($gateway, $payload);

        // Update intent with the provider-side reference.
        $this->intentRepository->update([
            'provider_intent_id' => $result['provider_intent_id'],
            'client_secret_reference' => $result['client_secret_reference'],
            'status' => PaymentIntentStatus::REQUIRES_ACTION,
        ], $intent->id);

        // Create a pending payment row.
        $this->paymentRepository->create([
            'tenant_id' => (int) $order->tenant_id,
            'order_id' => $order->id,
            'payment_intent_id' => $intent->id,
            'provider' => $gateway->provider,
            'amount' => $order->grand_total,
            'currency_id' => $order->currency_id,
            'status' => PaymentStatus::PENDING,
        ]);

        // Update order payment status.
        $order->update([
            'payment_status' => OrderPaymentStatus::PENDING,
        ]);

        return new PaymentInitiationResult(
            status: 'requires_action',
            redirectUrl: $result['redirect_url'],
            gatewayReference: $result['client_secret_reference'],
        );
    }

    /**
     * Initiate payment through a manual gateway (COD / Bank Transfer).
     */
    protected function initiateManual(
        Order $order,
        PaymentGateway $gateway,
        PaymentGatewayInterface $driver,
        PaymentIntent $intent,
    ): PaymentInitiationResult {
        $capabilities = $driver->capabilities();

        $paymentStatus = $capabilities->requiresProof
            ? PaymentStatus::AWAITING_CONFIRMATION
            : PaymentStatus::AWAITING_CONFIRMATION;

        $orderPaymentStatus = $capabilities->requiresProof
            ? OrderPaymentStatus::AWAITING_CONFIRMATION
            : OrderPaymentStatus::PENDING;

        // Mark intent as succeeded for manual gateways — the provider has
        // nothing to process, the intent is immediately "complete" from
        // the provider's perspective.
        $this->intentRepository->update([
            'status' => PaymentIntentStatus::SUCCEEDED,
        ], $intent->id);

        // Create the payment row in awaiting-confirmation state.
        $this->paymentRepository->create([
            'tenant_id' => (int) $order->tenant_id,
            'order_id' => $order->id,
            'payment_intent_id' => $intent->id,
            'provider' => $gateway->provider,
            'amount' => $order->grand_total,
            'currency_id' => $order->currency_id,
            'status' => $paymentStatus,
        ]);

        $order->update([
            'payment_status' => $orderPaymentStatus,
        ]);

        return new PaymentInitiationResult(
            status: $capabilities->requiresProof ? 'awaiting_confirmation' : 'pending',
            redirectUrl: null,
            gatewayReference: null,
        );
    }

    /**
     * Initiate zero-total settlement via system_credit.
     */
    protected function initiateZeroTotal(Order $order): PaymentInitiationResult
    {
        $this->ensureZeroTotalSettlement($order);

        return new PaymentInitiationResult(
            status: 'paid',
            redirectUrl: null,
            gatewayReference: null,
        );
    }

    /**
     * Process a webhook status into a payment state transition.
     */
    protected function processWebhookStatus(Payment $payment, string $status, array $normalized): void
    {
        $tenantId = (int) $payment->tenant_id;
        $provider = (string) $payment->provider;

        // Resolve the driver for capabilities check.
        $providerEnum = PaymentGatewayProvider::from($provider);
        $driver = $this->resolveDriver($providerEnum);
        $capabilities = $driver->capabilities();

        $order = $payment->order;

        match ($status) {
            'succeeded' => $this->transitionToPaid($payment, $order, $normalized),
            'failed' => $this->transitionToFailed($payment, $order),
            'refunded' => $this->transitionToRefunded(
                $payment,
                $order,
                $capabilities->supportsPartialRefund,
            ),
            'cancelled' => $this->transitionToCancelled($payment, $order),
            default => Log::info('Unknown webhook status received.', [
                'payment_id' => $payment->id,
                'status' => $status,
            ]),
        };
    }

    protected function transitionToPaid(Payment $payment, ?Order $order, array $normalized): void
    {
        $this->paymentRepository->update([
            'status' => PaymentStatus::PAID,
            'paid_at' => now(),
            'provider_transaction_id' => $normalized['provider_transaction_id'] ?? $payment->provider_transaction_id,
        ], $payment->id);

        if ($order) {
            $order->update([
                'payment_status' => OrderPaymentStatus::PAID,
                'paid_at' => now(),
            ]);
        }

        // Update intent status.
        if ($payment->payment_intent_id) {
            $this->intentRepository->update([
                'status' => PaymentIntentStatus::SUCCEEDED,
            ], $payment->payment_intent_id);
        }

        // Fire domain event — listeners wire to Order confirmation + inventory.
        PaymentSucceeded::dispatch($payment->fresh());
    }

    protected function transitionToFailed(Payment $payment, ?Order $order): void
    {
        $this->paymentRepository->update([
            'status' => PaymentStatus::FAILED,
        ], $payment->id);

        if ($order) {
            $order->update([
                'payment_status' => OrderPaymentStatus::FAILED,
            ]);
        }

        if ($payment->payment_intent_id) {
            $this->intentRepository->update([
                'status' => PaymentIntentStatus::FAILED,
            ], $payment->payment_intent_id);
        }

        PaymentFailed::dispatch($payment->fresh(), 'Webhook reported payment failed.');
    }

    protected function transitionToRefunded(Payment $payment, ?Order $order, bool $supportsPartial): void
    {
        // For a full refund from webhook, mark as REFUNDED.
        // Partial refunds are handled explicitly through the refund() method.
        $payment->update([
            'status' => PaymentStatus::REFUNDED,
            'refunded_amount' => $payment->amount,
            'refunded_at' => now(),
        ]);

        if ($order) {
            $order->update([
                'payment_status' => OrderPaymentStatus::REFUNDED,
            ]);
        }
    }

    protected function transitionToCancelled(Payment $payment, ?Order $order): void
    {
        $this->paymentRepository->update([
            'status' => PaymentStatus::FAILED,
        ], $payment->id);

        if ($order) {
            $order->update([
                'payment_status' => OrderPaymentStatus::FAILED,
            ]);
        }

        if ($payment->payment_intent_id) {
            $this->intentRepository->update([
                'status' => PaymentIntentStatus::CANCELLED,
            ], $payment->payment_intent_id);
        }

        PaymentFailed::dispatch($payment->fresh(), 'Payment cancelled by provider.');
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

    protected function extractShippingData(Order $order): array
    {
        $shipping = $order->addresses()->where('type', 'shipping')->first();

        if (! $shipping) {
            return [];
        }

        return [
            'first_name' => $shipping->first_name ?? '',
            'last_name' => $shipping->last_name ?? '',
            'email' => $order->user?->email ?? '',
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
        $billing = $order->addresses()->where('type', 'billing')->first();

        if (! $billing) {
            return [];
        }

        return [
            'first_name' => $billing->first_name ?? '',
            'last_name' => $billing->last_name ?? '',
            'email' => $order->user?->email ?? '',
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
