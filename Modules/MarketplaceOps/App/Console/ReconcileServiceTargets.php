<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\MarketplaceOps\App\Jobs\ProjectOrderTarget;

final class ReconcileServiceTargets extends Command
{
    protected $signature = 'marketplace-operations:reconcile';

    protected $description = 'Queue repair of vendor order monitoring projections from durable order history.';

    public function handle(): int
    {
        $count = 0;
        DB::table('orders')->whereNotNull('vendor_id')->where('status', '<>', 'pending')->select(['id', 'tenant_id'])
            ->chunkById(200, function ($orders) use (&$count): void {
                foreach ($orders as $order) {
                    ProjectOrderTarget::dispatch((int) $order->tenant_id, (int) $order->id);
                    $count++;
                }
            });
        $this->info('Queued '.$count.' monitoring projections.');

        return self::SUCCESS;
    }
}
