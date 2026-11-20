<?php

declare(strict_types=1);

namespace Modules\Cms\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class FanOutScheduledCmsPagesJob implements RunsWithoutTenancy, ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 60;

    public function handle(): void
    {
        DB::table('cms_pages')->select('cms_pages.tenant_id')->distinct()
            ->join('tenants', 'tenants.id', '=', 'cms_pages.tenant_id')->where('tenants.is_active', 1)
            ->where('cms_pages.scheduled_at', '<=', now())
            ->chunkById(100, function ($rows): void {
                foreach ($rows as $row) {
                    PublishScheduledCmsPagesJob::dispatch((int) $row->tenant_id)->onQueue('maintenance');
                }
            }, 'cms_pages.tenant_id', 'tenant_id');
    }
}
