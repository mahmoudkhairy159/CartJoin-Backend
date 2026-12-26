<?php

declare(strict_types=1);

namespace Modules\Payment\App\Services;

use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Payment\App\Contracts\PaymentEventRepositoryInterface;
use Modules\Payment\App\Contracts\PaymentRepositoryInterface;
use Modules\Payment\App\Contracts\PaymentServiceInterface;
use Modules\Payment\App\Contracts\TestPaymentServiceInterface;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Gateways\TestPaymobGateway;
use Modules\Payment\App\Models\Payment;
use Modules\Refund\App\Contracts\TestRefundConfirmationReadInterface;
use Modules\Refund\App\Enums\RefundStatus;

final class TestPaymentService implements TestPaymentServiceInterface
{
    public function __construct(
        private readonly PaymentRepositoryInterface $payments,
        private readonly PaymentEventRepositoryInterface $events,
        private readonly PaymentServiceInterface $service,
        private readonly Container $container,
    ) {}

    public function simulate(int $paymentId, int $userId, string $eventId, string $outcome): Payment
    {
        abort_unless(TestPaymobGateway::enabled(), 404);
        if (! Str::isUuid($eventId) || ! in_array($outcome, ['succeeded', 'failed'], true)) {
            throw ValidationException::withMessages(['payment' => __('payment::app.test.invalid')]);
        }

        return DB::transaction(function () use ($paymentId, $userId, $eventId, $outcome): Payment {
            $payment = $this->payments->findByIdForUser($paymentId, $userId, true);
            $intent = $payment->paymentIntent;
            abort_unless($payment->provider === PaymentGatewayProvider::PAYMOB
                && ($payment->metadata['is_test'] ?? false) === true
                && $intent && str_starts_with((string) $intent->provider_intent_id, 'CJTEST-'), 404);

            $key = hash('sha256', 'test-payment:'.$payment->tenant_id.':'.$payment->id.':'.$eventId);
            $existing = $this->events->findByIdempotencyKey($key);
            if ($existing && ($existing->payload['status'] ?? null) !== $outcome) {
                abort(409, __('payment::app.test.conflict'));
            }
            if (! $existing && $payment->status !== PaymentStatus::PENDING) {
                throw ValidationException::withMessages(['payment' => __('payment::app.test.finished')]);
            }
            $normalized = ['event_type' => 'payment.'.$outcome, 'status' => $outcome,
                'provider_transaction_id' => 'CJTEST-TXN-'.$payment->id,
                'provider_intent_id' => $intent->provider_intent_id, 'is_test' => true,
                'amount' => $payment->amount, 'currency_id' => $payment->currency_id];
            $event = $existing ?? $this->events->create([
                'tenant_id' => $payment->tenant_id, 'provider' => PaymentGatewayProvider::PAYMOB->value,
                'event_type' => 'test.payment.'.$outcome, 'provider_event_id' => $eventId,
                'payload' => $normalized, 'idempotency_key' => $key, 'processed' => 0,
            ]);
            $this->service->processWebhookEvent((int) $event->id, (int) $payment->id, $normalized);

            return $payment->fresh();
        });
    }

    /**
     * Trusted local seam that finishes a dispatched CJTEST-REFUND- leg.
     *
     * Everything it does is evidence-checked before anything is written:
     * the adapter must be enabled, the payment must be an authentic test
     * capture owned by this buyer in this storefront, and the named refund
     * must ALREADY exist, be dispatched by the test adapter, and be owned by
     * this buyer. The only write on the success path is a durable
     * payment_events row whose processing runs through the SAME pipeline as
     * a provider webhook (processWebhookEvent → routeRefundWebhook →
     * RefundService::markSucceeded/markFailed). No refund, money, headroom
     * or status is ever created or assigned directly here.
     */
    public function simulateRefund(int $paymentId, int $refundId, int $userId, string $eventId, string $outcome): array
    {
        abort_unless(TestPaymobGateway::enabled(), 404);
        if (! Str::isUuid($eventId) || ! in_array($outcome, ['succeeded', 'failed'], true)) {
            throw ValidationException::withMessages(['payment' => __('payment::app.test.invalid')]);
        }

        $reader = $this->confirmationReader();
        if ($reader === null) {
            abort(404, __('payment::app.test.unavailable'));
        }

        return DB::transaction(function () use ($paymentId, $refundId, $userId, $eventId, $outcome, $reader): array {
            // Tenant comes from resolved context and the buyer from the JWT —
            // both inside findByIdForUser; nothing is trusted from the body.
            $payment = $this->payments->findByIdForUser($paymentId, $userId, true);
            $intent = $payment->paymentIntent;
            abort_unless($payment->provider === PaymentGatewayProvider::PAYMOB
                && ($payment->metadata['is_test'] ?? false) === true
                && $intent && str_starts_with((string) $intent->provider_intent_id, 'CJTEST-')
                && $payment->provider_transaction_id === 'CJTEST-TXN-'.$payment->id, 404);

            // Only an EXISTING dispatched test leg of THIS buyer on THIS
            // payment is addressable. Wrong refund id, foreign buyer, foreign
            // tenant, real gateway refund or manual/undispatched leg → 404.
            $leg = $reader->findDispatchedTestRefund((int) $payment->tenant_id, (int) $payment->id, $refundId, $userId);
            abort_unless($leg !== null, 404, __('payment::app.test.refund-unavailable'));

            // Event identity is scoped to the exact refund leg, so partial
            // legs on a shared invoice payment can never collide or be
            // confirmed by each other's events.
            $key = hash('sha256', 'test-refund:'.$payment->tenant_id.':'.$payment->id.':'.$leg->refundId.':'.$eventId);
            $existing = $this->events->findByIdempotencyKey($key);
            if ($existing && ($existing->payload['status'] ?? null) !== $outcome) {
                abort(409, __('payment::app.test.conflict'));
            }
            // A NEW event may only drive a leg that is still pending on a
            // captured payment. A recorded event is always answered
            // idempotently — including after the leg (or payment) finished.
            if (! $existing && ($leg->status !== RefundStatus::PENDING->value
                || ! in_array($payment->status, [PaymentStatus::PAID, PaymentStatus::PARTIAL_REFUND], true))) {
                abort(404, __('payment::app.test.refund-finished'));
            }

            $normalized = [
                'event_type' => 'refund.'.$outcome,
                'status' => $outcome,
                'provider_refund_id' => $leg->providerRefundId,
                'provider_transaction_id' => (string) $payment->provider_transaction_id,
                'provider_intent_id' => $intent->provider_intent_id,
                'refund_id' => $leg->refundId,
                'order_id' => $leg->orderId,
                'is_test' => true,
                'amount' => $leg->amount,
                'currency_id' => $payment->currency_id,
                'failure_reason' => $outcome === 'failed' ? __('payment::app.test.refund-failure-reason') : null,
            ];
            $event = $existing ?? $this->events->create([
                'tenant_id' => $payment->tenant_id, 'provider' => PaymentGatewayProvider::PAYMOB->value,
                'event_type' => 'test.refund.'.$outcome, 'provider_event_id' => $eventId,
                'payload' => $normalized, 'idempotency_key' => $key, 'processed' => 0,
            ]);
            // The ONLY confirmation path: durable event → shared webhook
            // pipeline. markSucceeded/markFailed run inside it with the full
            // ledger, history, cache and downstream-cascade business rules.
            $this->service->processWebhookEvent((int) $event->id, (int) $payment->id, $normalized);

            return $this->formatLeg($reader, (int) $payment->tenant_id, (int) $payment->id, $refundId, $userId);
        });
    }

    /**
     * Lazily resolve Refund's read port. Payment never hard-depends on the
     * Refund module (same degradation rule as routeRefundWebhook): if the
     * port is absent the seam is inert, never a 500.
     */
    private function confirmationReader(): ?TestRefundConfirmationReadInterface
    {
        try {
            $reader = $this->container->make(TestRefundConfirmationReadInterface::class);
        } catch (BindingResolutionException) {
            return null;
        }

        return $reader instanceof TestRefundConfirmationReadInterface ? $reader : null;
    }

    /**
     * Safe customer response — refund identity and state only. Gateway
     * internals (provider_refund_id, failure_reason) are structurally
     * omitted, matching the customer refund resource contract.
     */
    private function formatLeg(TestRefundConfirmationReadInterface $reader, int $tenantId, int $paymentId, int $refundId, int $userId): array
    {
        $leg = $reader->findDispatchedTestRefund($tenantId, $paymentId, $refundId, $userId);

        abort_unless($leg !== null, 404, __('payment::app.test.refund-unavailable'));

        $status = RefundStatus::from($leg->status);

        return [
            'is_test' => true,
            'payment_id' => $leg->paymentId,
            'refund_id' => $leg->refundId,
            'order_id' => $leg->orderId,
            'status' => $status->value,
            'status_label' => $status->label(),
            'amount' => $leg->amount,
        ];
    }
}
