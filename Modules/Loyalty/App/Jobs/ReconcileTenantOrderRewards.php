<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Modules\Loyalty\App\Contracts\OrderRewardReconciliationInterface;
use Modules\Loyalty\App\Contracts\OrderRewardRepositoryInterface;

final class ReconcileTenantOrderRewards implements ShouldQueue
{
    use Dispatchable, Queueable, TenantAwareJob;

    public function __construct(public readonly int $tenantId)
    {
        $this->onQueue('maintenance');
    }

    public function handle(OrderRewardRepositoryInterface $repository, OrderRewardReconciliationInterface $rewards): void
    {
        $after = 0;
        do {
            $batch = $repository->candidates($this->tenantId, $after);
            foreach ($batch as $order) {
                $rewards->request($this->tenantId, (int) $order->id);
                $after = (int) $order->id;
            }
        } while ($batch->count() === 200);
    }
}
