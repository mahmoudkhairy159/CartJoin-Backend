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
use Illuminate\Support\Facades\Storage;
use Modules\Wallet\App\Enums\WalletExportStatus;
use Modules\Wallet\App\Models\WalletAccount;
use Modules\Wallet\App\Models\WalletExport;
use Modules\Wallet\App\Models\WalletLedgerEntry;

/**
 * Tenant-scoped, formula-safe export generator (T132).
 *
 * Neutralizes spreadsheet formula injection by prefixing a single quote to
 * cells beginning with =, +, -, @, tab, or CR. Tenant scope is fixed at the
 * row level; download permission is rechecked separately.
 */
final class GenerateWalletExportJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use TenantAwareJob;

    public function __construct(
        public readonly int $tenantId,
        public readonly string $exportPublicId,
    ) {
        $this->onQueue((string) config('wallet.queues.exports', 'exports'));
    }

    public function handle(): void
    {
        $export = DB::transaction(function (): ?WalletExport {
            $locked = WalletExport::query()
                ->where('tenant_id', $this->tenantId)
                ->where('public_id', $this->exportPublicId)
                ->lockForUpdate()
                ->first();

            if ($locked === null || in_array($locked->status, [WalletExportStatus::COMPLETED, WalletExportStatus::PROCESSING], true)) {
                return null;
            }

            $locked->update(['status' => WalletExportStatus::PROCESSING->value, 'started_at' => now()]);

            return $locked;
        }, 3);

        if ($export === null || $export->status === WalletExportStatus::COMPLETED) {
            return;
        }

        try {
            $rows = $this->collectRows($export);
            $csv = $this->toCsv($rows);
            $disk = (string) config('wallet.export_disk', 'local');
            $path = "wallet-exports/{$this->tenantId}/{$export->public_id}.csv";

            Storage::disk($disk)->put($path, $csv);

            $export->update([
                'status' => WalletExportStatus::COMPLETED->value,
                'storage_disk' => $disk,
                'file_path' => $path,
                'checksum' => hash('sha256', $csv),
                'row_count' => count($rows),
                'completed_at' => now(),
            ]);
        } catch (\Throwable $e) {
            $export->update([
                'status' => WalletExportStatus::FAILED->value,
                'failure_code' => 'generation_error',
            ]);
            throw $e;
        }
    }

    /**
     * Collect export rows, bounded by wallet.export_row_limit.
     *
     * The limit is enforced here rather than left implicit: an unbounded get()
     * over a large tenant's ledger loads every row into memory at once and can
     * exhaust the worker. Rows are read in id order so a truncated export is
     * deterministic, and the ordering is stable across retries.
     */
    private function collectRows(WalletExport $export): array
    {
        $limit = max(1, (int) config('wallet.export_row_limit', 100000));

        $query = match ($export->export_type) {
            'ledger' => WalletLedgerEntry::query()
                ->where('tenant_id', $export->tenant_id)
                ->select(['public_id', 'entry_type', 'amount', 'balance_after', 'description', 'created_at']),
            'accounts' => WalletAccount::query()
                ->where('tenant_id', $export->tenant_id)
                ->select(['public_id', 'user_id', 'currency_id', 'balance', 'held_balance', 'status']),
            default => null,
        };

        if ($query === null) {
            return [];
        }

        $rows = [];
        $query->orderBy('id')->chunk(1000, function ($chunk) use (&$rows, $limit): bool {
            foreach ($chunk as $record) {
                $rows[] = $record->toArray();
                if (count($rows) >= $limit) {
                    return false;
                }
            }

            return true;
        });

        return $rows;
    }

    /**
     * @param  array<int, array>  $rows
     */
    private function toCsv(array $rows): string
    {
        if (empty($rows)) {
            return '';
        }

        $headers = array_keys($rows[0]);
        $lines = [implode(',', array_map([$this, 'neutralize'], $headers))];

        foreach ($rows as $row) {
            $values = array_map(fn ($v) => $this->neutralize((string) ($v ?? '')), array_values($row));
            $lines[] = implode(',', $values);
        }

        return implode("\n", $lines);
    }

    /**
     * Neutralize spreadsheet formula injection.
     */
    private function neutralize(string $value): string
    {
        if (preg_match('/^[=+\-@\t\r]/', $value)) {
            return "'".$value;
        }

        $escaped = str_contains($value, ',') || str_contains($value, '"') || str_contains($value, "\n")
            ? '"'.str_replace('"', '""', $value).'"'
            : $value;

        return $escaped;
    }
}
