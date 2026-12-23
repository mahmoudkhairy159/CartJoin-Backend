<?php

declare(strict_types=1);

namespace Modules\Payment\App\Jobs;

use App\Contracts\Tenancy\ServicesExistingTenantObligations;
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
use Modules\Payment\App\Models\PaymentEvent;
use Modules\Payment\App\Reconciliation\CaseLedger;

/**
 * Re-dispatches payment events that were recorded but never processed.
 *
 * ProcessPaymentWebhookJob retries three times and then gives up, leaving the
 * event row at processed = false. Without a sweeper those events are lost:
 * the money moved at the provider but the order never reached `paid`. This job
 * is the safety net, scheduled every five minutes.
 *
 * BE-1: the re-dispatch loop is bounded. Each sweep tracks its attempts on
 * payment_events.retry_attempts and backs off exponentially from
 * payment_events.last_retry_at, so a deterministic failure no longer
 * produces three failed jobs every five minutes forever. Once the cap
 * (config('payment.webhook_retry_max_attempts'), default 10) is reached the
 * event stops being re-dispatched and a payment_event_review reconciliation
 * case is opened as its dead letter.
 *
 * Quarantined orphans (tenant_id = null) are skipped — they never matched a
 * payment, so there is nothing to transition.
 */
class RetryFailedPaymentWebhooksJob implements ServicesExistingTenantObligations, ShouldQueue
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

                if (! $payment || (int) $payment->tenant_id !== (int) $event->tenant_id) {
                    Log::warning('Unprocessed payment event has no resolvable payment.', [
                        'event_id' => $event->id,
                    ]);

                    return;
                }

                // Dead letter: at the cap the event is handed to the
                // reconciliation desk and never re-dispatched again. The
                // ledger dedupes on (tenant, kind, subject_key), so the
                // case opens exactly once.
                $attempts = (int) $event->retry_attempts;
                if ($attempts >= $this->maxAttempts()) {
                    $this->deadLetter($event, $payment);

                    return;
                }

                // Exponential backoff from the last attempt: 10, 20, 40 ...
                // minutes, plateauing at 6 hours — the sweeper runs every
                // five minutes, so the backoff is what spaces the retries.
                if ($event->last_retry_at !== null
                    && $event->last_retry_at->gt(now()->subMinutes($this->backoffMinutes($attempts)))) {
                    return;
                }

                // Only one concurrent sweeper may claim this delivery. If it
                // stops before dispatch, normal backoff reopens the claim.
                $claimed = PaymentEvent::query()->where('tenant_id', $this->tenantId)
                    ->whereKey($event->id)->where('processed', false)
                    ->where('retry_attempts', $attempts)->update([
                        'retry_attempts' => $attempts + 1,
                        'last_retry_at' => now(),
                    ]);
                if ($claimed !== 1) {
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

    protected function maxAttempts(): int
    {
        return max(1, (int) config('payment.webhook_retry_max_attempts', 10));
    }

    /**
     * Minutes to wait after the Nth attempt before the next re-dispatch.
     * 10 → 20 → 40 → 80 → 160 → 320, plateauing at 360.
     */
    protected function backoffMinutes(int $attempts): int
    {
        return min(5 * 2 ** max(0, $attempts), 360);
    }

    /**
     * Open the dead-letter reconciliation case for an event that exhausted
     * its retries. Idempotent: CaseLedger::open() returns the existing case
     * when one is already open for this subject.
     */
    protected function deadLetter(PaymentEvent $event, $payment): void
    {
        app(CaseLedger::class)->open('payment', (int) $event->tenant_id, 'payment_event_review', 'event:'.$event->id, [
            'payment_event_id' => (int) $event->id,
            'payment_id' => (int) $payment->id,
            'payment_intent_id' => $payment->payment_intent_id === null ? null : (int) $payment->payment_intent_id,
            'invoice_id' => $payment->invoice_id === null ? null : (int) $payment->invoice_id,
            'order_id' => $payment->order_id === null ? null : (int) $payment->order_id,
            'provider' => (string) $event->provider,
            'amount' => (string) $payment->amount,
            'currency_id' => (int) $payment->currency_id,
        ], 'webhook_retry_cap_reached');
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
}
