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
            $recovery->runForPayment($event->payment, $event->reason);
        } catch (\Throwable $error) {
            Log::warning('Payment decline cleanup will resume in the background.', [
                'tenant_id' => (int) $event->payment->tenant_id,
                'payment_id' => (int) $event->payment->id,
                'error_type' => $error::class,
            ]);
        }
    }
}
