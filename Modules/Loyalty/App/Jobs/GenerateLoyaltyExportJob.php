<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Modules\Loyalty\App\Enums\LoyaltyExportStatus;
use Modules\Loyalty\App\Models\LoyaltyAccount;
use Modules\Loyalty\App\Models\LoyaltyAdjustmentRequest;
use Modules\Loyalty\App\Models\LoyaltyExport;
use Modules\Loyalty\App\Models\LoyaltyPointLot;
use Modules\Loyalty\App\Models\LoyaltyTransaction;

/**
 * Queued export generator. Writes to tenant-isolated storage, neutralizes
 * spreadsheet formula injection, records checksum + row count. Authorization
 * is rechecked at download time, not here.
 */
final class GenerateLoyaltyExportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAwareJob;

    public function __construct(public readonly int $tenantId, public readonly int $exportId)
    {
        $this->onQueue((string) config('loyalty.queues.exports', 'exports'));
    }

    public function handle(): void
    {
        $export = LoyaltyExport::query()
            ->where('tenant_id', $this->tenantId)
            ->whereKey($this->exportId)
            ->first();
        if ($export === null || $export->status === LoyaltyExportStatus::COMPLETED) {
            return;
        }

        $export->update(['status' => LoyaltyExportStatus::PROCESSING->value, 'started_at' => now()]);

        try {
            $rows = $this->collectRows($export);
            [$path, $rowCount] = $this->writeCsv($export, $rows);
            $export->update([
                'status' => LoyaltyExportStatus::COMPLETED->value,
                'storage_path' => $path,
                'row_count' => $rowCount,
                'completed_at' => now(),
                'checksum' => hash_file('sha256', Storage::disk($export->storage_disk)->path($path)),
            ]);
        } catch (\Throwable $e) {
            $export->update([
                'status' => LoyaltyExportStatus::FAILED->value,
                'failure_code' => substr($e->getMessage(), 0, 64),
            ]);
            throw $e;
        }
    }

    private function collectRows(LoyaltyExport $export): array
    {
        $limit = max(1, (int) config('loyalty.export_row_limit', 100000));

        return match ((int) $export->report_type) {
            1 => LoyaltyTransaction::query()
                ->where('tenant_id', $this->tenantId)
                ->orderBy('id')->limit($limit)
                ->get(['public_id', 'loyalty_account_id', 'type', 'points', 'balance_before', 'balance_after', 'effective_at'])
                ->map(fn ($row): array => [
                    $row->public_id, $row->loyalty_account_id, $row->type->value,
                    $row->points, $row->balance_before, $row->balance_after, $row->effective_at,
                ])->all(),
            2 => LoyaltyAccount::query()
                ->where('tenant_id', $this->tenantId)
                ->orderBy('id')->limit($limit)
                ->get(['public_id', 'user_id', 'loyalty_program_id', 'status', 'points_balance', 'reserved_points', 'qualifying_points'])
                ->map(fn ($row): array => [
                    $row->public_id, $row->user_id, $row->loyalty_program_id,
                    $row->status->value, $row->points_balance, $row->reserved_points, $row->qualifying_points,
                ])->all(),
            3 => LoyaltyPointLot::query()
                ->where('tenant_id', $this->tenantId)
                ->orderBy('id')->limit($limit)
                ->get(['public_id', 'loyalty_account_id', 'original_points', 'remaining_points', 'reserved_points', 'status', 'expires_at'])
                ->map(fn ($row): array => [
                    $row->public_id, $row->loyalty_account_id, $row->original_points,
                    $row->remaining_points, $row->reserved_points, $row->status->value, $row->expires_at,
                ])->all(),
            4 => LoyaltyAdjustmentRequest::query()
                ->where('tenant_id', $this->tenantId)
                ->orderBy('id')->limit($limit)
                ->get(['public_id', 'loyalty_account_id', 'points', 'reason_code', 'status', 'maker_id', 'checker_id', 'decided_at'])
                ->map(fn ($row): array => [
                    $row->public_id, $row->loyalty_account_id, $row->points,
                    $row->reason_code, $row->status->value, $row->maker_id, $row->checker_id, $row->decided_at,
                ])->all(),
            default => throw new \InvalidArgumentException('Unsupported loyalty export report type.'),
        };
    }

    /**
     * Write rows to tenant-isolated storage and neutralize leading formula
     * characters (=, +, -, @, tab, CR) per spreadsheet-injection safety.
     */
    private function writeCsv(LoyaltyExport $export, array $rows): array
    {
        $path = 'loyalty-exports/'.$this->tenantId.'/'.$export->public_id.'.csv';
        $disk = Storage::disk($export->storage_disk);
        $disk->put($path, '');

        foreach ($rows as $row) {
            $safe = array_map(fn ($v) => $this->neutralizeFormula((string) $v), $row);
            $disk->append($path, implode(',', array_map(fn ($v) => '"'.str_replace('"', '""', $v).'"', $safe)));
        }

        return [$path, count($rows)];
    }

    private function neutralizeFormula(string $value): string
    {
        if ($value === '') {
            return '';
        }
        $first = $value[0];
        if (in_array($first, ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
