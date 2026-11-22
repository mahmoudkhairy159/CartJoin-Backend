<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Enums\TenantAdminExportJobStatus;
use Modules\TenantAdmin\App\Exports\TenantAdminsExport;
use Modules\TenantAdmin\App\Models\TenantAdminExportJob;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Repositories\TenantAdminRepository;
use Modules\TenantAdmin\App\Services\TenantStaffPolicy;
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

        $disk = 'local';
        $path = $this->artifactPath($job);
        try {
            if (! $this->isAuthorized($job)) {
                $this->cancelUnauthorized($job);

                return;
            }

            $filters = $job->filters_snapshot ?? [];
            if ($job->requester_guard === 'tenant-api') {
                unset($filters['tenant_id']);
                $filters['tenantId'] = (int) $job->tenant_id;
            }
            $export = new TenantAdminsExport($filters, 1000);

            Excel::store($export, $path, $disk, ExcelFormat::XLSX);
            if (! $this->isAuthorized($job)) {
                Storage::disk($disk)->delete($path);
                $this->cancelUnauthorized($job);

                return;
            }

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
            Storage::disk($disk)->delete($path);
            $job->update([
                'status' => TenantAdminExportJobStatus::QUEUED->value,
                'failure_code' => 'generation_error',
                'error_message' => null,
            ]);

            Log::error('Tenant-admin export generation failed.', [
                'public_id' => $job->public_id,
                'exception_type' => $e::class,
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
                'error_message' => null,
            ]);

        Log::error('Tenant-admin export failed permanently.', [
            'job_id' => $this->publicId,
            'exception_type' => $exception::class,
        ]);
    }

    private function isAuthorized(TenantAdminExportJob $job): bool
    {
        if ($job->requester_guard === 'admin-api') {
            try {
                app(TenantStaffPolicy::class)->platformActor((int) $job->requester_id, 'tenant-admins.export');
            } catch (AuthorizationException) {
                return false;
            }

            return true;
        }
        if ($job->requester_guard !== 'tenant-api') {
            return false;
        }

        $tenantId = (int) $job->tenant_id;
        if ($tenantId < 1 || ! Tenant::withoutActiveScope()->where('is_active', 1)->whereKey($tenantId)->exists()) {
            return false;
        }

        return TenantAdmin::query()->where('tenant_id', $tenantId)->eligible()->where('branch_access_restricted', 0)->with('role')
            ->find($job->requester_id)?->hasPermission('tenant-admins.export') ?? false;
    }

    private function cancelUnauthorized(TenantAdminExportJob $job): void
    {
        $job->update([
            'status' => TenantAdminExportJobStatus::FAILED->value,
            'failure_code' => 'authorization_changed',
            'error_message' => null,
        ]);
    }

    private function artifactPath(TenantAdminExportJob $job): string
    {
        $scope = $job->requester_guard === 'tenant-api' ? 'tenant-'.(int) $job->tenant_id : 'platform';

        return 'tenant_admin_exports/'.$scope.'/'.$this->publicId.'/tenant_admins_export.xlsx';
    }
}
