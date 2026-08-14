<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Modules\Vendor\App\Enums\VendorExportJobStatus;
use Modules\Vendor\App\Models\VendorExportJob;

/**
 * PERF-001: deletes the stored workbook and marks expired export/import-preview
 * jobs as EXPIRED so downloads and status polling stop referencing stale files.
 */
final class PruneVendorExportJobsCommand extends Command
{
    protected $signature = 'vendors:prune-export-jobs {--chunk=200 : Rows processed per chunk}';

    protected $description = 'Delete expired vendor export/import-preview job artifacts and mark the jobs expired.';

    public function handle(): int
    {
        $chunkSize = max(1, (int) $this->option('chunk'));
        $pruned = 0;

        VendorExportJob::query()
            ->where('status', VendorExportJobStatus::COMPLETED->value)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->chunkById($chunkSize, function ($jobs) use (&$pruned): void {
                foreach ($jobs as $job) {
                    if ($job->file_path !== null && $job->storage_disk !== null) {
                        Storage::disk($job->storage_disk)->delete($job->file_path);
                    }

                    $job->update([
                        'status' => VendorExportJobStatus::EXPIRED->value,
                        'file_path' => null,
                    ]);
                    $pruned++;
                }
            });

        $this->components->info("Expired {$pruned} vendor export/import-preview job(s).");

        return self::SUCCESS;
    }
}
