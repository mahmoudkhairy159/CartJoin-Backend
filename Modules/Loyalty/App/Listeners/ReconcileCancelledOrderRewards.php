<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Listeners;

use Modules\Loyalty\App\Contracts\OrderRewardReconciliationInterface;
use Modules\Order\App\Events\OrderCancelled;

final class ReconcileCancelledOrderRewards
{
    public function __construct(private readonly OrderRewardReconciliationInterface $rewards) {}

    public function handle(OrderCancelled $event): void
    {
        $this->rewards->request((int) $event->order->tenant_id, (int) $event->order->id);
    }
}
