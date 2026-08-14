<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Tenant\App\Enums\TenantExportJobStatus;
use Modules\Tenant\App\Exports\TenantsExport;
use Modules\Tenant\App\Models\TenantExportJob;
use Modules\Tenant\App\Repositories\TenantRepository;
use Throwable;

/**
 * PERF-001: generates the tenants XLSX export on the `exports` queue instead
 * of inside the request (see documentation/gaps-enhancements-bugs/Tenant/PERF-001-*.md).
 */
final class GenerateTenantsExportJob implements RunsWithoutTenancy, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 900;

    public int $tries = 2;

    public function __construct(
        public readonly string $publicId,
    ) {
        $this->onQueue((string) config('tenant.queues.exports', 'exports'));
    }

    public function handle(): void
    {
        $job = DB::transaction(function (): ?TenantExportJob {
            $locked = TenantExportJob::query()
                ->where('public_id', $this->publicId)
                ->lockForUpdate()
                ->first();

            if ($locked === null || $locked->status->isTerminal()) {
                return null;
            }

            $locked->update(['status' => TenantExportJobStatus::PROCESSING->value, 'started_at' => now()]);

            return $locked;
        });

        if ($job === null) {
            return;
        }

        try {
            $filters = $job->filters_snapshot ?? [];
            $export = new TenantsExport($filters, 1000);
            $disk = (string) config('tenant.export_disk', 'local');
            $path = 'tenant_exports/'.$job->public_id.'.xlsx';

            Excel::store($export, $path, $disk, \Maatwebsite\Excel\Excel::XLSX);

            $rowCount = app(TenantRepository::class)->getTenantsCountForExport($filters);

            $job->update([
                'status' => TenantExportJobStatus::COMPLETED->value,
                'storage_disk' => $disk,
                'file_path' => $path,
                'row_count' => $rowCount,
                'completed_at' => now(),
                'expires_at' => now()->addHours((int) config('tenant.export_job_expiry_hours', 24)),
            ]);
        } catch (Throwable $e) {
            $job->update([
                'status' => TenantExportJobStatus::FAILED->value,
                'failure_code' => 'generation_error',
                'error_message' => $e->getMessage(),
            ]);

            Log::error('Tenant export generation failed.', [
                'public_id' => $job->public_id,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    public function failed(Throwable $exception): void
    {
        TenantExportJob::query()
            ->where('public_id', $this->publicId)
            ->where('status', '!=', TenantExportJobStatus::COMPLETED->value)
            ->update([
                'status' => TenantExportJobStatus::FAILED->value,
                'failure_code' => 'job_failed_permanently',
                'error_message' => $exception->getMessage(),
            ]);
    }
}
