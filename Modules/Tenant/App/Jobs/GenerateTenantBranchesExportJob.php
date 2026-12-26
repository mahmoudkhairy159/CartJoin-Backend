<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use Modules\BaseModule\App\Jobs\Concerns\ProcessesSpreadsheetRequests;
use Modules\Tenant\App\Enums\TenantBranchExportJobStatus;
use Modules\Tenant\App\Enums\TenantBranchExportJobType;
use Modules\Tenant\App\Exports\TenantBranchesExport;
use Modules\Tenant\App\Models\TenantBranchExportJob;
use Throwable;

/**
 * PERF-001: generates the tenant branches XLSX export on the `exports` queue
 * instead of inside the request (see documentation/gaps-enhancements-bugs/Tenant/PERF-001-*.md).
 */
final class GenerateTenantBranchesExportJob implements RunsWithoutTenancy, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, ProcessesSpreadsheetRequests, Queueable, SerializesModels;

    public int $timeout = 900;

    public int $tries = 2;

    public function __construct(
        public readonly string $publicId,
    ) {
        $this->onQueue((string) config('tenant.queues.exports', 'exports'));
    }

    private function generate(): void
    {
        $job = $this->claimSpreadsheet(TenantBranchExportJob::class, TenantBranchExportJobType::EXPORT, TenantBranchExportJobStatus::PROCESSING);

        if ($job === null) {
            return;
        }

        try {
            $export = new TenantBranchesExport($job->public_id);
            $disk = (string) config('tenant.export_disk', 'local');
            $path = 'tenant_branch_exports/'.$job->public_id.'.xlsx';

            if (! Excel::store($export, $path, $disk, \Maatwebsite\Excel\Excel::XLSX)) {
                throw new \RuntimeException('Export file could not be stored.');
            }

            $rowCount = $export->query()->count();

            $this->recordProgress($job, [
                'status' => TenantBranchExportJobStatus::COMPLETED->value,
                'storage_disk' => $disk,
                'file_path' => $path,
                'row_count' => $rowCount,
                'completed_at' => now(),
                'expires_at' => now()->addHours((int) config('tenant.export_job_expiry_hours', 24)),
            ]);
        } catch (Throwable $e) {
            if (isset($disk, $path)) {
                Storage::disk($disk)->delete($path);
            }
            Log::error('Tenant branch export generation failed.', [
                'public_id' => $job->public_id,
                'exception_type' => $e::class,
            ]);

            throw $e;
        }
    }

    public function failed(Throwable $exception): void
    {
        TenantBranchExportJob::query()
            ->where('public_id', $this->publicId)->where('type', TenantBranchExportJobType::EXPORT)
            ->whereIn('status', [TenantBranchExportJobStatus::QUEUED->value, TenantBranchExportJobStatus::PROCESSING->value])
            ->update([
                'status' => TenantBranchExportJobStatus::FAILED->value,
                'failure_code' => 'job_failed_permanently',
                'error_message' => null,
            ]);
    }
}
