<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Listeners;

use Modules\Loyalty\App\Contracts\OrderRewardReconciliationInterface;
use Modules\Refund\App\Events\RefundSucceeded;

/** Restore and reverse from all settled allocations together, independent of event order. */
final class ApplyRefundLoyaltyCompensation
{
    public function __construct(private readonly OrderRewardReconciliationInterface $rewards) {}

    public function handle(RefundSucceeded $event): void
    {
        $this->rewards->request((int) $event->refund->tenant_id, (int) $event->refund->order_id);
    }
}
