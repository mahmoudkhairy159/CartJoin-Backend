<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Listeners;

use Modules\Loyalty\App\Contracts\OrderRewardReconciliationInterface;
use Modules\Order\App\Events\OrderDelivered;

/** Persist the delivery signal synchronously; queued reconciliation re-reads settled facts. */
final class AwardDeliveredOrderLoyalty
{
    public function __construct(private readonly OrderRewardReconciliationInterface $rewards) {}

    public function handle(OrderDelivered $event): void
    {
        $this->rewards->request((int) $event->order->tenant_id, (int) $event->order->id, $event->isTest ?? false);
    }
}
