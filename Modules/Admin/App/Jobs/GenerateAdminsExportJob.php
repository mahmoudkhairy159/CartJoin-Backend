<?php

declare(strict_types=1);

namespace Modules\Admin\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Admin\App\Enums\AdminExportJobStatus;
use Modules\Admin\App\Exports\AdminsExport;
use Modules\Admin\App\Models\AdminExportJob;
use Modules\Admin\App\Repositories\AdminRepository;
use Throwable;

/**
 * PERF-001: generates the admins XLSX export on the `exports` queue instead
 * of inside the request (see documentation/gaps-enhancements-bugs/Admin/PERF-001-*.md).
 */
final class GenerateAdminsExportJob implements RunsWithoutTenancy, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 900;

    public int $tries = 2;

    public function __construct(
        public readonly string $publicId,
    ) {
        $this->onQueue((string) config('admin.queues.exports', 'exports'));
    }

    public function handle(): void
    {
        $lock = Cache::lock('admin-export:'.$this->publicId, $this->timeout + 30);
        if (! $lock->get()) {
            return;
        }

        try {
            $this->generate();
        } finally {
            $lock->release();
        }
    }

    private function generate(): void
    {
        $job = DB::transaction(function (): ?AdminExportJob {
            $locked = AdminExportJob::query()
                ->where('public_id', $this->publicId)
                ->lockForUpdate()
                ->first();

            if ($locked === null || $locked->status->isTerminal()) {
                return null;
            }

            $locked->update(['status' => AdminExportJobStatus::PROCESSING->value, 'started_at' => now()]);

            return $locked;
        });

        if ($job === null) {
            return;
        }

        try {
            $filters = $job->filters_snapshot ?? [];
            $export = new AdminsExport($filters, 1000);
            $disk = (string) config('admin.export_disk', 'local');
            $path = 'admin_exports/'.$job->public_id.'.xlsx';

            if (! Excel::store($export, $path, $disk, \Maatwebsite\Excel\Excel::XLSX)) {
                throw new \RuntimeException('Admin export file could not be stored.');
            }

            $rowCount = app(AdminRepository::class)->getAdminsCountForExport($filters);

            $job->update([
                'status' => AdminExportJobStatus::COMPLETED->value,
                'storage_disk' => $disk,
                'file_path' => $path,
                'row_count' => $rowCount,
                'completed_at' => now(),
                'expires_at' => now()->addHours((int) config('admin.export_job_expiry_hours', 24)),
            ]);
        } catch (Throwable $e) {
            Log::error('Admin export generation failed.', [
                'public_id' => $job->public_id,
                'exception_type' => $e::class,
            ]);

            throw $e;
        }
    }

    public function failed(Throwable $exception): void
    {
        AdminExportJob::query()
            ->where('public_id', $this->publicId)
            ->whereIn('status', [AdminExportJobStatus::QUEUED->value, AdminExportJobStatus::PROCESSING->value])
            ->update([
                'status' => AdminExportJobStatus::FAILED->value,
                'failure_code' => 'job_failed_permanently',
                'error_message' => null,
            ]);
    }
}
