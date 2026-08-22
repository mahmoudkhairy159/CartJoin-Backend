<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Modules\TenantAdmin\App\Enums\TenantAdminExportJobStatus;
use Modules\TenantAdmin\App\Exports\TenantAdminsExport;
use Modules\TenantAdmin\App\Models\TenantAdminExportJob;
use Modules\TenantAdmin\App\Repositories\TenantAdminRepository;
use Throwable;

/**
 * PERF-001: generates the tenant-admin export workbook off the API request
 * worker. Filters are persisted before dispatch and pre-scoped by the caller:
 * platform admins may export across tenants, while the tenant surface
 * force-merges its authenticated tenant id.
 */
final class ExportTenantAdminsJob implements RunsWithoutTenancy, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 900;

    public int $tries = 2;

    public function __construct(
        public readonly string $publicId,
    ) {
        $this->onQueue('exports');
    }

    public function handle(): void
    {
        $job = DB::transaction(function (): ?TenantAdminExportJob {
            $locked = TenantAdminExportJob::query()
                ->where('public_id', $this->publicId)
                ->lockForUpdate()
                ->first();

            if ($locked === null || $locked->status->isTerminal()) {
                return null;
            }

            $locked->update([
                'status' => TenantAdminExportJobStatus::PROCESSING->value,
                'started_at' => now(),
            ]);

            return $locked;
        });

        if ($job === null) {
            return;
        }

        try {
            $filters = $job->filters_snapshot ?? [];
            $export = new TenantAdminsExport($filters, 1000);
            $disk = 'local';
            $path = $this->artifactPath();

            Excel::store($export, $path, $disk, ExcelFormat::XLSX);

            $rowCount = app(TenantAdminRepository::class)->getTenantAdminsCountForExport($filters);

            $job->update([
                'status' => TenantAdminExportJobStatus::COMPLETED->value,
                'storage_disk' => $disk,
                'file_path' => $path,
                'row_count' => $rowCount,
                'completed_at' => now(),
                'expires_at' => now()->addHours((int) config('tenantadmin.export_job_expiry_hours', 24)),
            ]);

            Log::info('Tenant-admin export completed.', [
                'job_id' => $job->public_id,
                'path' => $path,
            ]);
        } catch (Throwable $e) {
            $job->update([
                'status' => TenantAdminExportJobStatus::FAILED->value,
                'failure_code' => 'generation_error',
                'error_message' => $e->getMessage(),
            ]);

            Log::error('Tenant-admin export generation failed.', [
                'public_id' => $job->public_id,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    public function failed(Throwable $exception): void
    {
        TenantAdminExportJob::query()
            ->where('public_id', $this->publicId)
            ->where('status', '!=', TenantAdminExportJobStatus::COMPLETED->value)
            ->update([
                'status' => TenantAdminExportJobStatus::FAILED->value,
                'failure_code' => 'job_failed_permanently',
                'error_message' => $exception->getMessage(),
            ]);

        Log::error('Tenant-admin export failed permanently.', [
            'job_id' => $this->publicId,
            'error' => $exception->getMessage(),
        ]);
    }

    private function artifactPath(): string
    {
        return 'tenant_admin_exports/'.$this->publicId.'/tenant_admins_export_'.now()->format('Y_m_d_H_i_s').'.xlsx';
    }
}
