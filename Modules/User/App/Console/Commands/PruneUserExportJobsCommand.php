<?php

declare(strict_types=1);

namespace Modules\User\App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Modules\User\App\Enums\UserExportJobStatus;
use Modules\User\App\Models\UserExportJob;

/**
 * PERF-001: deletes the stored workbook and marks expired export/import-preview
 * jobs as EXPIRED so downloads and status polling stop referencing stale files.
 */
final class PruneUserExportJobsCommand extends Command
{
    protected $signature = 'users:prune-export-jobs {--chunk=200 : Rows processed per chunk}';

    protected $description = 'Delete expired user export/import-preview job artifacts and mark the jobs expired.';

    public function handle(): int
    {
        $chunkSize = max(1, (int) $this->option('chunk'));
        $pruned = 0;

        UserExportJob::query()
            ->where('status', UserExportJobStatus::COMPLETED->value)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->chunkById($chunkSize, function ($jobs) use (&$pruned): void {
                foreach ($jobs as $job) {
                    if ($job->file_path !== null && $job->storage_disk !== null) {
                        Storage::disk($job->storage_disk)->delete($job->file_path);
                    }

                    $job->update([
                        'status' => UserExportJobStatus::EXPIRED->value,
                        'file_path' => null,
                    ]);
                    $pruned++;
                }
            });

        $this->components->info("Expired {$pruned} user export/import-preview job(s).");

        return self::SUCCESS;
    }
}
