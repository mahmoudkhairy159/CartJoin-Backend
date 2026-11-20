<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Listeners;

use Modules\Loyalty\App\Contracts\OrderRewardReconciliationInterface;
use Modules\OrderReturn\App\Enums\ReturnStatus;
use Modules\OrderReturn\App\Events\ReturnStatusChanged;

final class ReconcileReturnedOrderRewards
{
    public function __construct(private readonly OrderRewardReconciliationInterface $rewards) {}

    public function handle(ReturnStatusChanged $event): void
    {
        if ($event->to === ReturnStatus::REFUNDED) {
            $this->rewards->request((int) $event->return->tenant_id, (int) $event->return->order_id);
        }
    }
}
