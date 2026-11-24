<?php

declare(strict_types=1);

namespace Modules\Search\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class PruneSearchQueryLogs implements RunsWithoutTenancy, ShouldBeUnique, ShouldQueue
{
    use Dispatchable, Queueable;

    public int $uniqueFor = 86400;

    public function __construct()
    {
        $this->onQueue('maintenance');
    }

    public function handle(): void
    {
        $cutoff = now()->subDays(30);
        DB::table('search_result_clicks')->where('created_at', '<', $cutoff)->select(['id', 'tenant_id'])
            ->chunkById(1000, function (Collection $rows): void {
                foreach ($rows->groupBy('tenant_id') as $tenantId => $tenantRows) {
                    DB::table('search_result_clicks')->where('tenant_id', $tenantId)
                        ->whereIn('id', $tenantRows->pluck('id'))->delete();
                }
            });

        // Retention applies to suspended stores as well. Only the row IDs and tenant IDs cross scopes.
        DB::table('search_query_logs')->select('id', 'tenant_id')
            ->where(fn ($rows) => $rows->whereNull('created_at')->orWhere('created_at', '<', $cutoff))
            ->chunkById(1000, function (Collection $rows): void {
                foreach ($rows->groupBy('tenant_id') as $tenantId => $tenantRows) {
                    DB::table('search_query_logs')->where('tenant_id', $tenantId)->whereIn('id', $tenantRows->pluck('id'))->delete();
                }
            });
    }
}
