<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Wallet\App\Enums\WalletExportStatus;
use Modules\Wallet\App\Models\WalletExport;

/**
 * Generate the nightly tenant/currency liability snapshot (T131).
 *
 * Snapshot evidence is persisted as a tenant-scoped export row with a stable
 * as-of timestamp. No financial authority is mutated.
 */
final class GenerateWalletLiabilitySnapshotJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use TenantAwareJob;

    public function __construct(public readonly int $tenantId)
    {
        $this->onQueue((string) config('wallet.queues.liability', 'maintenance'));
    }

    public function handle(\Modules\Wallet\App\Queries\WalletLiabilityPeriodQuery $period): void
    {
        DB::transaction(function () use ($period) {
            DB::table('tenants')->where('id', $this->tenantId)->lockForUpdate()->firstOrFail();
            $asOf = now('UTC');
            if (WalletExport::query()->where('tenant_id', $this->tenantId)->where('export_type', 'liability-snapshot')
                ->whereDate('requested_at', $asOf->toDateString())->exists()) {
                return;
            }
            $report = $period->execute($this->tenantId, ['cutoff_at' => $asOf]);
            WalletExport::query()->create(['public_id' => (string) Str::uuid(), 'tenant_id' => $this->tenantId,
                'export_type' => 'liability-snapshot', 'filter_snapshot' => $report, 'cutoff_at' => $report['cutoff_at'],
                'reconciliation_run_public_id' => $report['reconciliation_run_public_id'],
                'status' => WalletExportStatus::COMPLETED->value, 'row_count' => count($report['rows']),
                'requested_at' => $asOf, 'completed_at' => $asOf, 'expires_at' => $asOf->copy()->addDays((int) config('wallet.export_retention_days', 7))]);
        }, 3);
    }
}
