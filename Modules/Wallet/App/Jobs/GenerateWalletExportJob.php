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
use Illuminate\Support\Str;
use Modules\Wallet\App\Enums\WalletExportStatus;
use Modules\Wallet\App\Models\WalletExport;
use Modules\Wallet\App\Queries\WalletHistoryQuery;
use Modules\Wallet\App\Queries\WalletLiabilityPeriodQuery;
use Modules\Wallet\App\Support\Money;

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

    public int $tries = 4;

    public array $backoff = [15, 60, 180];

    public function handle(): void
    {
        $token = (string) Str::uuid();
        $export = DB::transaction(function () use ($token) {
            $row = WalletExport::query()->where('tenant_id', $this->tenantId)->where('public_id', $this->exportPublicId)->lockForUpdate()->first();
            if (! $row || $row->expires_at?->isPast() || in_array($row->status, [WalletExportStatus::EXPIRED, WalletExportStatus::COMPLETED, WalletExportStatus::FAILED], true)
                || ($row->status === WalletExportStatus::PROCESSING && $row->updated_at->gt(now()->subMinutes(15)))) {
                return null;
            }
            $row->update(['lease_token' => $token, 'started_at' => now(), 'storage_disk' => (string) config('wallet.export_disk', 'local'), 'status' => WalletExportStatus::PROCESSING, 'failure_code' => null]);

            return $row;
        }, 3);
        if (! $export) {
            return;
        }
        $claim = WalletExport::query()->where('tenant_id', $this->tenantId)->whereKey($export->id)->where('lease_token', $token);
        $disk = $export->storage_disk;
        $path = "wallet-exports/{$this->tenantId}/{$export->public_id}/{$token}.csv";
        $stream = tmpfile();
        try {
            if ($stream === false) {
                throw new \RuntimeException('Cannot allocate temporary export file');
            }
            [$columns, $rows] = $this->rows($export);
            $count = 0;
            $limit = max(1, (int) config('wallet.export_row_limit', 100000));
            $truncated = false;
            $this->write($stream, $columns);
            foreach ($rows as $row) {
                if ($count === $limit) {
                    $truncated = true;
                    break;
                }
                $cells = [];
                foreach ($columns as $column) {
                    $value = (string) (((array) $row)[$column] ?? '');
                    if (in_array($column, ['opening_balance', 'credits', 'debits', 'closing_balance', 'held_amount',
                        'available_liability', 'balance', 'held_balance', 'amount', 'balance_after'], true)) {
                        $value = \Modules\BaseModule\App\Support\ExportMoney::format($value);
                    }
                    $cells[] = preg_match('/^[\s]*[=+\-@]|^[\t\r\n]/', $value)
                        && ! preg_match('/^-?[\d,]+\.\d{2}$/D', $value) ? "'".$value : $value;
                }
                $this->write($stream, $cells);
                if (++$count % 1000 === 0) {
                    if (! (clone $claim)->where('expires_at', '>', now())->exists()) {
                        return;
                    }
                    (clone $claim)->update(['updated_at' => now()]);
                }
            }
            rewind($stream);
            $hash = hash_init('sha256');
            hash_update_stream($hash, $stream);
            rewind($stream);
            if (! Storage::disk($disk)->put($path, $stream, 'private')) {
                throw new \RuntimeException('Wallet export storage write failed');
            }
            $updated = (clone $claim)->where('expires_at', '>', now())->update(['status' => WalletExportStatus::COMPLETED->value,
                'storage_disk' => $disk, 'file_path' => $path, 'checksum' => hash_final($hash), 'row_count' => $count,
                'truncated' => (int) $truncated, 'completed_at' => now(), 'lease_token' => null]);
            if (! $updated) {
                Storage::disk($disk)->delete($path);
            }
        } catch (\Throwable $error) {
            (clone $claim)->update(['status' => $this->attempts() >= $this->tries ? WalletExportStatus::FAILED->value : WalletExportStatus::QUEUED->value, 'failure_code' => 'generation_error', 'lease_token' => null]);
            throw $error;
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    private function write($stream, array $cells): void
    {
        if (fputcsv($stream, $cells, ',', '"', '', "\r\n") === false) {
            throw new \RuntimeException('Wallet export stream write failed');
        }
    }

    private function rows(WalletExport $export): array
    {
        $filters = $export->filter_snapshot ?? [];
        $cutoff = $export->cutoff_at ?? $export->requested_at;
        if ($export->export_type === 'liability') {
            $report = app(WalletLiabilityPeriodQuery::class)
                ->execute($this->tenantId, [...$filters, 'cutoff_at' => $cutoff]);

            return [['currency_id', 'currency_code', 'opening_balance', 'credits', 'debits', 'closing_balance', 'held_amount', 'available_liability',
                'active_accounts', 'unknown_account_status_count', 'open_cases', 'unknown_case_status_count', 'cutoff_at', 'reconciliation_run_public_id'], $report['rows']];
        }
        $ledger = $export->export_type === 'ledger';
        if (! $ledger && $export->export_type !== 'accounts') {
            throw new \UnexpectedValueException('Unknown wallet export type');
        }
        if (! $ledger) {
            $history = app(WalletHistoryQuery::class);
            $asOf = $history->cutoff([...$filters, 'cutoff_at' => $cutoff]);
            $rows = $history->accountBalances($this->tenantId, $filters, $asOf)->lazyById(500, 'a.id', 'id')
                ->map(function ($row) {
                    $row->balance = Money::normalize((string) $row->balance);
                    $row->held_balance = Money::normalize((string) $row->held_balance);
                    $row->status = $row->status ?? 'unknown';

                    return $row;
                });

            return [['public_id', 'user_id', 'currency_id', 'balance', 'held_balance', 'status', 'cutoff_at'], $rows];
        }
        $columns = ['public_id', 'wallet_account_id', 'currency_id', 'entry_type', 'amount', 'balance_after', 'source_type', 'source_id', 'description', 'created_at'];
        $query = DB::table('wallet_ledger_entries')->where('tenant_id', $this->tenantId)
            ->where('created_at', '<=', $cutoff)->select(['id', ...$columns])
            ->when($filters['currency_id'] ?? null, fn ($q, $v) => $q->where('currency_id', $v))
            ->when($filters['date_from'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($filters['date_to'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '<=', $v));
        if (isset($filters['ledger_through_id'])) {
            $query->where('id', '<=', $filters['ledger_through_id']);
        }

        return [$columns, $query->lazyById(500)];
    }
}
