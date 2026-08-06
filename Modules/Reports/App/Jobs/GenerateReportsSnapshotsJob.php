<?php

declare(strict_types=1);

namespace Modules\Reports\App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;
use Modules\Reports\App\Contracts\ReportServiceInterface;

class GenerateReportsSnapshotsJob implements ShouldQueue
{
    use Dispatchable, Queueable;

    public function handle(ReportServiceInterface $service): void
    {
        $start = now()->subDay()->toDateString();
        $end = $start;
        foreach (DB::table('tenants')->pluck('id') as $tenantId) {
            foreach (['revenue', 'orders', 'inventory', 'coupons', 'payments', 'shipping', 'products', 'users'] as $type) {
                try { $service->generateSnapshot($type, (int) $tenantId, null, 'daily', $start, $end); } catch (\Throwable $exception) { report($exception); }
            }
        }
    }
}
