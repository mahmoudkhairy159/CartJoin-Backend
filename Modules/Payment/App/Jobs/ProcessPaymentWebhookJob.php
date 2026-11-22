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
use Modules\Payment\App\Contracts\PaymentServiceInterface;

/**
 * Processes a recorded payment webhook event on the critical queue.
 *
 * The ingestion path (signature verification, normalization, idempotency
 * check, payment/intent resolution, event row write) runs synchronously
 * in the webhook controller request. This job performs the state
 * transition on the Payment/Order/Intent and marks the event as processed.
 *
 * Retry policy: 3 attempts with exponential backoff. The payment_event
 * row stays `processed = false` until a successful run.
 */
class ProcessPaymentWebhookJob implements ShouldQueue, ServicesExistingTenantObligations
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAwareJob;

    public int $tries = 3;

    public int $timeout = 60;

    /**
     * BE-3 (audit L6): the explicit backoff the docblock always promised —
     * three attempts with exponential spacing (30s → 120s → 300s), so a
     * transient lock or DB hiccup is retried without hammering the row.
     */
    public function backoff(): array
    {
        return [30, 120, 300];
    }

    public function __construct(
        public readonly int $eventId,
        public readonly int $paymentId,
        public readonly array $normalized,
        public readonly int $tenantId,
    ) {
        // The queue cannot be a property: Queueable declares $queue with no
        // default, and redeclaring it with one is an incompatible trait
        // composition that fatals on class load under PHP 8.4.
        $this->onQueue('critical');
    }

    public function handle(PaymentServiceInterface $paymentService): void
    {
        try {
            $paymentService->processWebhookEvent(
                $this->eventId,
                $this->paymentId,
                $this->normalized,
            );
        } catch (\Throwable $e) {
            Log::error('ProcessPaymentWebhookJob failed.', [
                'event_id' => $this->eventId,
                'payment_id' => $this->paymentId,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }
}
