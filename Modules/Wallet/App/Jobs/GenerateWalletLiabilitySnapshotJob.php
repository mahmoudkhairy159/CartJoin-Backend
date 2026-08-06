<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Wallet\App\Enums\WalletExportStatus;
use Modules\Wallet\App\Models\WalletAccount;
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

    public function __construct(public readonly ?int $tenantId = null)
    {
        $this->onQueue((string) config('wallet.queues.liability', 'maintenance'));
    }

    public function handle(): void
    {
        $batch = (int) config('wallet.liability_batch_size', 500);

        WalletAccount::query()
            ->select('tenant_id')->distinct()->orderBy('tenant_id')
            ->when($this->tenantId, fn ($q, $tenantId) => $q->where('tenant_id', $tenantId))
            ->chunk($batch, function ($rows): void {
                foreach ($rows as $row) {
                    $this->snapshotTenant((int) $row->tenant_id);
                }
            });
    }

    private function snapshotTenant(int $tenantId): void
    {
        $asOf = now();

        $rows = DB::table('wallet_accounts')
            ->where('tenant_id', $tenantId)
            ->selectRaw('currency_id, SUM(balance) AS posted, SUM(held_balance) AS held, COUNT(*) AS accounts')
            ->groupBy('currency_id')
            ->get();

        WalletExport::query()->create([
            'public_id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'export_type' => 'liability-snapshot',
            'filter_snapshot' => ['as_of' => $asOf->toIso8601String(), 'rows' => $rows->all()],
            'status' => WalletExportStatus::COMPLETED->value,
            'row_count' => $rows->count(),
            'requested_at' => $asOf,
            'completed_at' => now(),
            'expires_at' => now()->addDays((int) config('wallet.export_retention_days', 7)),
        ]);
    }
}
