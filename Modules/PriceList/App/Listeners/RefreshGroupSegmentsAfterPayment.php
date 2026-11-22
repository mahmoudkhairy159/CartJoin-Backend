<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Listeners;

use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Modules\Payment\App\Events\PaymentSucceeded;
use Modules\PriceList\App\Jobs\EvaluateGroupSegments;
use Modules\Refund\App\Events\RefundSucceeded;
use Modules\User\App\Events\TenantCustomerEligibilityChanged;

final class RefreshGroupSegmentsAfterPayment implements ShouldHandleEventsAfterCommit
{
    public function handle(PaymentSucceeded|RefundSucceeded|TenantCustomerEligibilityChanged $event): void
    {
        $tenantId = (int) match (true) {
            $event instanceof PaymentSucceeded => $event->payment->tenant_id,
            $event instanceof RefundSucceeded => $event->refund->tenant_id,
            default => $event->tenantId,
        };
        if ($tenantId > 0) {
            try {
                EvaluateGroupSegments::dispatch($tenantId);
            } catch (\Throwable $exception) {
                report(new \RuntimeException('Customer segment dispatch failed: '.$exception::class));
            }
        }
    }
}
