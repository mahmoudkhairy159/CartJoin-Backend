<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\SettlementPayout\App\Contracts\SettlementSettingServiceInterface;
use Modules\SettlementPayout\App\Enums\SettlementCadence;

/**
 * Discover relationships whose settlement period is due and dispatch one
 * generation job per relationship. Runs on the `maintenance` queue, carries
 * only scalar scope, and is retry-safe (overlapping discovery collapses at
 * the generation job via period uniqueness).
 */
class DiscoverDueSettlementPeriodsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAwareJob;

    public function __construct(public readonly int $tenantId)
    {
        $this->onQueue('maintenance');
    }

    public function handle(SettlementSettingServiceInterface $settings): void
    {
        // Scheduled cadences only (manual relationships are generated on demand).
        $relationships = DB::table('tenant_vendor_settlement_settings')
            ->where('tenant_id', $this->tenantId)
            ->whereIn('cadence', SettlementCadence::scheduled())
            ->where('is_enabled', 1)
            ->get(['tenant_id', 'vendor_id', 'currency_id']);

        foreach ($relationships as $rel) {
            try {
                $period = $settings->resolveDuePeriod((int) $rel->tenant_id, (int) $rel->vendor_id);
                if ($period === null || $period->isManual()) {
                    continue;
                }

                GenerateSettlementJob::dispatch(
                    tenantId: (int) $rel->tenant_id,
                    vendorId: (int) $rel->vendor_id,
                    currencyId: (int) $rel->currency_id,
                    periodStart: $period->start,
                    periodEnd: $period->end,
                    timezone: $period->timezone,
                    scheduled: true,
                );
            } catch (\Throwable $e) {
                // One relationship failing must not stop discovery for others.
                Log::warning('SettlementPayout discovery failed for relationship', [
                    'tenant_id' => $rel->tenant_id,
                    'vendor_id' => $rel->vendor_id,
                    'reason' => $e->getMessage(),
                ]);
            }
        }
    }
}
