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
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Modules\TenantAdmin\App\Contracts\TenantAdminExportJobRepositoryInterface;
use Modules\TenantAdmin\App\Enums\TenantAdminExportJobStatus;
use Modules\TenantAdmin\App\Enums\TenantAdminExportJobType;
use Modules\TenantAdmin\App\Exports\TenantAdminsExport;
use Modules\TenantAdmin\App\Models\TenantAdminExportJob;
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
        $lock = Cache::lock(self::class.':'.$this->publicId, $this->timeout + 30);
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
        $jobs = app(TenantAdminExportJobRepositoryInterface::class);
        $job = DB::transaction(function () use ($jobs): ?TenantAdminExportJob {
            $locked = $jobs->lockRunnable($this->publicId, TenantAdminExportJobType::EXPORT);
            if ($locked === null) {
                return null;
            }

            $jobs->persist($locked, [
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

            $export = new TenantAdminsExport($job);
            if (! Excel::store($export, $path, $disk, ExcelFormat::XLSX)) {
                throw new \RuntimeException('Tenant staff export could not be written.');
            }
            if (! $this->isAuthorized($job)) {
                Storage::disk($disk)->delete($path);
                $this->cancelUnauthorized($job);

                return;
            }

            $rowCount = $export->query()->count();

            $jobs->persist($job, [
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
            $jobs->persist($job, [
                'status' => TenantAdminExportJobStatus::QUEUED->value,
                'storage_disk' => null,
                'file_path' => null,
                'row_count' => null,
                'completed_at' => null,
                'expires_at' => null,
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
        app(TenantAdminExportJobRepositoryInterface::class)->failRunnable($this->publicId, TenantAdminExportJobType::EXPORT);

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

        return app(TenantAdminExportJobRepositoryInterface::class)
            ->eligibleRequester((int) $job->tenant_id, (int) $job->requester_id)
            ?->hasPermission('tenant-admins.export') ?? false;
    }

    private function cancelUnauthorized(TenantAdminExportJob $job): void
    {
        app(TenantAdminExportJobRepositoryInterface::class)->persist($job, [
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
