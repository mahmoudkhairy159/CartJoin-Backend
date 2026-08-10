<?php

declare(strict_types=1);

namespace Modules\Reports\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Modules\Reports\App\Models\CommerceReportSnapshot;

class CleanOldReportSnapshotsJob implements ShouldQueue
{
    use Dispatchable, Queueable, TenantAwareJob;

    public function __construct(public readonly int $tenantId) {}

    public function handle(): void
    {
        CommerceReportSnapshot::query()
            ->where('tenant_id', $this->tenantId)
            ->where('created_at', '<', now()->subDays(90))
            ->delete();
    }
}
