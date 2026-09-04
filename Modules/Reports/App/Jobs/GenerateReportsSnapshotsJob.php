<?php

declare(strict_types=1);

namespace Modules\Reports\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Modules\Reports\App\Contracts\ReportServiceInterface;

class GenerateReportsSnapshotsJob implements ShouldQueue
{
    use Dispatchable, Queueable, TenantAwareJob;

    public function __construct(public readonly int $tenantId) {}

    public function handle(ReportServiceInterface $service): void
    {
        $start = now()->subDay()->toDateString();
        $end = $start;
        foreach (['revenue', 'orders', 'inventory', 'coupons', 'payments', 'shipping', 'products', 'users', 'refunds', 'profit'] as $type) {
            try {
                $service->generateSnapshot($type, $this->tenantId, null, 'daily', $start, $end);
            } catch (\Throwable $exception) {
                report($exception);
            }
        }
    }
}
