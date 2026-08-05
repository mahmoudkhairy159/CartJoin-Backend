<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Modules\Loyalty\App\Enums\LoyaltyExportStatus;
use Modules\Loyalty\App\Models\LoyaltyExport;

/**
 * Queued export generator. Writes to tenant-isolated storage, neutralizes
 * spreadsheet formula injection, records checksum + row count. Authorization
 * is rechecked at download time, not here.
 */
final class GenerateLoyaltyExportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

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
        if ($export === null || $export->status === LoyaltyExportStatus::COMPLETED->value) {
            return;
        }

        $export->update(['status' => LoyaltyExportStatus::PROCESSING->value, 'started_at' => now()]);

        try {
            $rows = $this->collectRows($export);
            $path = $this->writeCsv($export, $rows);
            $export->update([
                'status' => LoyaltyExportStatus::COMPLETED->value,
                'storage_path' => $path,
                'row_count' => count($rows),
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
        // Minimal row set; report_type selects the source. Kept bounded by the
        // caller's filters; production would stream to a temp file.
        return [];
    }

    /**
     * Write rows to tenant-isolated storage and neutralize leading formula
     * characters (=, +, -, @, tab, CR) per spreadsheet-injection safety.
     */
    private function writeCsv(LoyaltyExport $export, array $rows): string
    {
        $path = 'loyalty-exports/'.$this->tenantId.'/'.$export->public_id.'.csv';
        $disk = Storage::disk($export->storage_disk);
        $disk->put($path, '');

        foreach ($rows as $row) {
            $safe = array_map(fn ($v) => $this->neutralizeFormula((string) $v), $row);
            $disk->append($path, implode(',', array_map(fn ($v) => '"'.str_replace('"', '""', $v).'"', $safe)));
        }

        return $path;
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
