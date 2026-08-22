<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Modules\TenantAdmin\App\Enums\TenantAdminExportJobStatus;
use Modules\TenantAdmin\App\Models\TenantAdminExportJob;

final class PruneTenantAdminExportJobsCommand extends Command
{
    protected $signature = 'tenant-admins:prune-export-jobs {--chunk=200 : Rows processed per chunk}';

    protected $description = 'Delete expired tenant-admin export/import-preview artifacts and mark the jobs expired.';

    public function handle(): int
    {
        $chunkSize = max(1, (int) $this->option('chunk'));
        $pruned = 0;

        TenantAdminExportJob::query()
            ->where('status', TenantAdminExportJobStatus::COMPLETED->value)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->chunkById($chunkSize, function ($jobs) use (&$pruned): void {
                foreach ($jobs as $job) {
                    if ($job->file_path !== null && $job->storage_disk !== null) {
                        Storage::disk($job->storage_disk)->delete($job->file_path);
                    }

                    $job->update([
                        'status' => TenantAdminExportJobStatus::EXPIRED->value,
                        'file_path' => null,
                    ]);
                    $pruned++;
                }
            });

        $this->components->info("Expired {$pruned} tenant-admin export/import-preview job(s).");

        return self::SUCCESS;
    }
}
