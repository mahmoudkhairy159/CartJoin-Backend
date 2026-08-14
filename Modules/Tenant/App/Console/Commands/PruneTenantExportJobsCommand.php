<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Modules\Tenant\App\Enums\TenantExportJobStatus;
use Modules\Tenant\App\Models\TenantExportJob;

/**
 * PERF-001: deletes the stored workbook and marks expired export/import-preview
 * jobs as EXPIRED so downloads and status polling stop referencing stale files.
 */
final class PruneTenantExportJobsCommand extends Command
{
    protected $signature = 'tenants:prune-export-jobs {--chunk=200 : Rows processed per chunk}';

    protected $description = 'Delete expired tenant export/import-preview job artifacts and mark the jobs expired.';

    public function handle(): int
    {
        $chunkSize = max(1, (int) $this->option('chunk'));
        $pruned = 0;

        TenantExportJob::query()
            ->where('status', TenantExportJobStatus::COMPLETED->value)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->chunkById($chunkSize, function ($jobs) use (&$pruned): void {
                foreach ($jobs as $job) {
                    if ($job->file_path !== null && $job->storage_disk !== null) {
                        Storage::disk($job->storage_disk)->delete($job->file_path);
                    }

                    $job->update([
                        'status' => TenantExportJobStatus::EXPIRED->value,
                        'file_path' => null,
                    ]);
                    $pruned++;
                }
            });

        $this->components->info("Expired {$pruned} tenant export/import-preview job(s).");

        return self::SUCCESS;
    }
}
