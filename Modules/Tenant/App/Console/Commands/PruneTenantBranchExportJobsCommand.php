<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Modules\Tenant\App\Enums\TenantBranchExportJobStatus;
use Modules\Tenant\App\Models\TenantBranchExportJob;

/**
 * PERF-001: deletes the stored workbook and marks expired tenant branch
 * export/import-preview jobs as EXPIRED so downloads and status polling stop
 * referencing stale files.
 */
final class PruneTenantBranchExportJobsCommand extends Command
{
    protected $signature = 'tenant-branches:prune-export-jobs {--chunk=200 : Rows processed per chunk}';

    protected $description = 'Delete expired tenant branch export/import-preview job artifacts and mark the jobs expired.';

    public function handle(): int
    {
        $chunkSize = max(1, (int) $this->option('chunk'));
        $pruned = 0;

        TenantBranchExportJob::query()
            ->where('status', TenantBranchExportJobStatus::COMPLETED->value)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->chunkById($chunkSize, function ($jobs) use (&$pruned): void {
                foreach ($jobs as $job) {
                    if ($job->file_path !== null && $job->storage_disk !== null) {
                        Storage::disk($job->storage_disk)->delete($job->file_path);
                    }

                    $job->update([
                        'status' => TenantBranchExportJobStatus::EXPIRED->value,
                        'file_path' => null,
                    ]);
                    $pruned++;
                }
            });

        $this->components->info("Expired {$pruned} tenant branch export/import-preview job(s).");

        return self::SUCCESS;
    }
}
