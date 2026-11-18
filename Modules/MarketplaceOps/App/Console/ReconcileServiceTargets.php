<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\Console;

use Illuminate\Console\Command;
use Modules\MarketplaceOps\App\Contracts\ServiceTargetRepositoryInterface;
use Modules\MarketplaceOps\App\Jobs\ProjectOrderTarget;

final class ReconcileServiceTargets extends Command
{
    protected $signature = 'marketplace-operations:reconcile';

    protected $description = 'Queue repair of vendor order monitoring projections from durable order history.';

    public function handle(ServiceTargetRepositoryInterface $repository): int
    {
        $count = 0;
        $lastId = 0;
        do {
            $orders = $repository->reconciliationBatch($lastId);
            foreach ($orders as $order) {
                ProjectOrderTarget::dispatch((int) $order->tenant_id, (int) $order->id);
                $lastId = (int) $order->id;
                $count++;
            }
        } while ($orders->count() === 200);
        $this->info('Queued '.$count.' monitoring projections.');

        return self::SUCCESS;
    }
}
