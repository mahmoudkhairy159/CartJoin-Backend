<?php

declare(strict_types=1);

namespace Modules\Reports\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Modules\Reports\App\Contracts\CommerceReportSnapshotRepositoryInterface;

class CleanOldReportSnapshotsJob implements ShouldQueue
{
    use Dispatchable, Queueable, TenantAwareJob;

    public function __construct(public readonly int $tenantId) {}

    public function handle(CommerceReportSnapshotRepositoryInterface $snapshots): void
    {
        $snapshots->pruneForTenant($this->tenantId);
    }
}
