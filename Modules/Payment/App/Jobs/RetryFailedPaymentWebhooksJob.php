<?php

declare(strict_types=1);

namespace Modules\Payment\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Modules\Payment\App\Contracts\PaymentGatewayInterface;
use Modules\Payment\App\Contracts\PaymentServiceInterface;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentEvent;

/**
 * Re-dispatches payment events that were recorded but never processed.
 *
 * ProcessPaymentWebhookJob retries three times and then gives up, leaving the
 * event row at processed = false. Without a sweeper those events are lost:
 * the money moved at the provider but the order never reached `paid`. This job
 * is the safety net, scheduled every five minutes.
 *
 * Quarantined orphans (tenant_id = null) are skipped — they never matched a
 * payment, so there is nothing to transition.
 */
class RetryFailedPaymentWebhooksJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAwareJob;

    public int $tries = 1;

    public int $timeout = 300;

    /**
     * Events younger than this are still in the hands of the original job's
     * own retry/backoff cycle; re-dispatching them would double-process.
     */
    protected const MIN_AGE_MINUTES = 10;

    protected const BATCH_SIZE = 200;

    public function __construct(public readonly int $tenantId)
    {
        $this->onQueue('maintenance');
    }

    public function handle(PaymentServiceInterface $paymentService): void
    {
        $cutoff = now()->subMinutes(self::MIN_AGE_MINUTES);

        PaymentEvent::query()
            ->where('tenant_id', $this->tenantId)
            ->where('processed', false)
            ->whereNotNull('tenant_id')
            ->where('created_at', '<=', $cutoff)
            ->orderBy('id')
            ->limit(self::BATCH_SIZE)
            ->each(function (PaymentEvent $event) use ($paymentService): void {
                $normalized = $this->normalize($event);

                // Resolve through the exact same rules ingestion uses
                // (transaction ID first, intent ID second) so an event that
                // only ever carried a provider intent reference is still
                // recoverable here — not just events resolved by
                // transaction ID (BUG-013).
                $payment = $paymentService->resolvePaymentFromNormalizedWebhook(
                    $event->provider,
                    $normalized,
                );

                if (! $payment) {
                    Log::warning('Unprocessed payment event has no resolvable payment.', [
                        'event_id' => $event->id,
                        'idempotency_key' => $event->idempotency_key,
                    ]);

                    return;
                }

                ProcessPaymentWebhookJob::dispatch(
                    (int) $event->id,
                    (int) $payment->id,
                    $normalized,
                    (int) $event->tenant_id,
                );
            });
    }

    /**
     * Re-derive the normalized shape from the stored raw payload, so the retry
     * runs through exactly the same driver logic as the original ingestion.
     */
    protected function normalize(PaymentEvent $event): array
    {
        $provider = PaymentGatewayProvider::from($event->provider);

        /** @var PaymentGatewayInterface $driver */
        $driver = app("payment-gateway.{$provider->value}");

        return $driver->handleWebhook($event->payload ?? []);
    }

    protected function resolvePayment(PaymentEvent $event): ?Payment
    {
        $normalized = $this->normalize($event);

        if (! empty($normalized['provider_transaction_id'])) {
            $payment = Payment::where('tenant_id', $event->tenant_id)
                ->where('provider', $event->provider)
                ->where('provider_transaction_id', $normalized['provider_transaction_id'])
                ->first();

            if ($payment) {
                return $payment;
            }
        }

        return null;
    }
}
