<?php

declare(strict_types=1);

namespace Modules\Payment\App\Listeners;

use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Log;
use Modules\Payment\App\Events\PaymentFailed;
use Modules\Payment\App\Services\PaymentDeclineRecovery;

/**
 * Fast attempt for the durable child-order and invoice work retained at decline.
 */
class FailOrderOnPaymentFailed
{
    public function __construct(
        protected readonly Container $container,
    ) {}

    public function handle(PaymentFailed $event): void
    {
        $recovery = $this->container->make(PaymentDeclineRecovery::class);
        try {
            if (($event->payment->metadata['checkout_closed_by_provider'] ?? false) !== true) {
                $recovery->retainLegacyFailure($event->payment);
            }
            // BE-3: the decline itself no longer cancels anything. The retry
            // window (config payment.decline_retry_window_hours, measured
            // from the first failure) keeps the invoice payable — the buyer
            // may start a new attempt with any allowed method. The durable
            // decline cases now carry a future due date, and the scheduled
            // ReconcilePaymentWork sweep cancels the orders and the draft
            // invoice once the window lapses.
        } catch (\Throwable $error) {
            Log::warning('Payment decline cleanup will resume in the background.', [
                'tenant_id' => (int) $event->payment->tenant_id,
                'payment_id' => (int) $event->payment->id,
                'error_type' => $error::class,
            ]);
        }
    }
}
