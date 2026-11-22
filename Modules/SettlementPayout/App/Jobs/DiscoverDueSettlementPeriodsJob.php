<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Jobs;

use App\Contracts\Tenancy\ServicesExistingTenantObligations;
use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Modules\SettlementPayout\App\Enums\SettlementCadence;

/**
 * Discover relationships whose settlement period is due and dispatch one
 * bounded catch-up job per approved relationship on the maintenance queue.
 */
class DiscoverDueSettlementPeriodsJob implements ShouldQueue, ServicesExistingTenantObligations
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAwareJob;

    public function __construct(public readonly int $tenantId)
    {
        $this->onQueue('maintenance');
    }

    public function handle(): void
    {
        DB::table('tenant_vendor_settlement_settings as setting')
            ->join('tenant_vendors as relationship', function ($join): void {
                $join->on('relationship.tenant_id', '=', 'setting.tenant_id')
                    ->on('relationship.vendor_id', '=', 'setting.vendor_id');
            })
            ->where('setting.tenant_id', $this->tenantId)
            ->where('relationship.status', 2) // APPROVED
            ->whereIn('setting.cadence', SettlementCadence::scheduled())
            ->where('setting.is_enabled', 1)
            ->whereNotNull('setting.closing_day')
            ->select(['setting.id', 'setting.vendor_id'])
            ->chunkById(100, function ($relationships): void {
                foreach ($relationships as $relationship) {
                    CloseDueSettlementPeriodsJob::dispatch($this->tenantId, (int) $relationship->vendor_id);
                }
            }, 'setting.id', 'id');
    }
}
