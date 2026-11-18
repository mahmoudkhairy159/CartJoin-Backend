<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Modules\Loyalty\App\Contracts\OrderRewardReconciliationInterface;

final class ReconcileOrderRewards implements ShouldQueue
{
    use Dispatchable, Queueable, TenantAwareJob;

    public int $tries = 1;

    public function __construct(public readonly int $tenantId, public readonly int $orderId)
    {
        $this->onQueue('critical');
    }

    public function handle(OrderRewardReconciliationInterface $rewards): void
    {
        $rewards->reconcile($this->tenantId, $this->orderId);
    }
}
