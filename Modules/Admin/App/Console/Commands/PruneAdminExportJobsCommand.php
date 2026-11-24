<?php

declare(strict_types=1);

namespace Modules\Admin\App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Modules\Admin\App\Enums\AdminExportJobStatus;
use Modules\Admin\App\Models\AdminExportJob;

/**
 * PERF-001: deletes the stored workbook and marks expired export/import-preview
 * jobs as EXPIRED so downloads and status polling stop referencing stale files.
 */
final class PruneAdminExportJobsCommand extends Command
{
    protected $signature = 'admins:prune-export-jobs {--chunk=200 : Rows processed per chunk}';

    protected $description = 'Delete expired admin export/import-preview job artifacts and mark the jobs expired.';

    public function handle(): int
    {
        $chunkSize = max(1, (int) $this->option('chunk'));
        $pruned = 0;

        AdminExportJob::query()
            ->where('status', AdminExportJobStatus::COMPLETED->value)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->chunkById($chunkSize, function ($jobs) use (&$pruned): void {
                foreach ($jobs as $job) {
                    if ($job->file_path !== null && $job->storage_disk !== null) {
                        $disk = Storage::disk($job->storage_disk);
                        if (! $disk->delete($job->file_path) && $disk->exists($job->file_path)) {
                            continue;
                        }
                    }

                    $job->update([
                        'status' => AdminExportJobStatus::EXPIRED->value,
                        'file_path' => null,
                    ]);
                    $pruned++;
                }
            });

        $this->components->info("Expired {$pruned} admin export/import-preview job(s).");

        return self::SUCCESS;
    }
}
