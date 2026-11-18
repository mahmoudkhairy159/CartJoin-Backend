<?php

declare(strict_types=1);

namespace Modules\Payment\App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Payment\App\Contracts\PaymentServiceInterface;
use Modules\Payment\App\Contracts\TestPaymentServiceInterface;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Gateways\TestPaymobGateway;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Repositories\PaymentEventRepository;
use Modules\Payment\App\Repositories\PaymentRepository;

final class TestPaymentService implements TestPaymentServiceInterface
{
    public function __construct(
        private readonly PaymentRepository $payments,
        private readonly PaymentEventRepository $events,
        private readonly PaymentServiceInterface $service,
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
}
