<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Services;

use App\Traits\HandlesExcelImport;
use App\Traits\UploadFileTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\BaseModule\App\Contracts\PlatformSpreadsheetJobRepositoryInterface;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Core\App\Contracts\WorkingHoursServiceInterface;
use Modules\Tenant\App\Contracts\TenantRepositoryInterface;
use Modules\Tenant\App\Contracts\TenantServiceInterface;
use Modules\Tenant\App\Enums\TenantExportJobStatus;
use Modules\Tenant\App\Enums\TenantExportJobType;
use Modules\Tenant\App\Exceptions\TenantLifecycleConflict;
use Modules\Tenant\App\Jobs\GenerateTenantsExportJob;
use Modules\Tenant\App\Jobs\GenerateTenantsImportPreviewJob;
use Modules\Tenant\App\Jobs\ImportTenantsJob;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantExportJob;
use Modules\TenantAdmin\App\Contracts\TenantAdminServiceInterface;

class TenantService extends BaseService implements TenantServiceInterface
{
    use HandlesExcelImport;
    use UploadFileTrait;

    public function __construct(
        private readonly PlatformSpreadsheetJobRepositoryInterface $spreadsheets,

        protected TenantRepositoryInterface $tenantRepository,
        protected WorkingHoursServiceInterface $workingHoursService,
        protected TenantAdminServiceInterface $tenantAdminService,
    ) {}

    protected function getRepository(): TenantRepositoryInterface
    {
        return $this->tenantRepository;
    }

    public function createOne(array $data): Model
    {
        return parent::createOne([...$data, 'launch_required' => 1]);
    }

    public function provisionFromAdmin(array $data, int $adminId, ?string $idempotencyKey): Model
    {
        $key = $idempotencyKey === null ? null : 'admin:'.$adminId.':'.$idempotencyKey;
        $fingerprint = null;
        if ($key !== null) {
            $payload = $data;
            if (($payload['image'] ?? null) instanceof UploadedFile) {
                $payload['image'] = hash_file('sha256', $payload['image']->getPathname());
            }
            $fingerprint = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
            $existing = $this->tenantRepository->findByProvisioningKey($key);
            if ($existing !== null) {
                return $this->provisioningReplay($existing, $fingerprint);
            }
        }

        try {
            $this->assertProvisioningFieldsAvailable($data);

            return $this->createOne([...$data, 'provisioning_key' => $key, 'provisioning_fingerprint' => $fingerprint]);
        } catch (\Exception $exception) {
            $winner = $key === null ? null : $this->tenantRepository->findByProvisioningKey($key);
            if ($winner !== null) {
                return $this->provisioningReplay($winner, $fingerprint);
            }

            $this->assertProvisioningFieldsAvailable($data);

            throw $exception;
        }
    }

    private function provisioningReplay(Tenant $tenant, string $fingerprint): Tenant
    {
        if (! hash_equals($tenant->provisioning_fingerprint ?? '', $fingerprint)) {
            throw new TenantLifecycleConflict('provisioning_key_reused');
        }

        return $tenant;
    }

    private function assertProvisioningFieldsAvailable(array $data): void
    {
        $conflicts = $this->tenantRepository->provisioningConflicts($data);
        if ($conflicts !== []) {
            throw ValidationException::withMessages(array_combine($conflicts, array_map(fn (string $field) => __('validation.unique', ['attribute' => $field]), $conflicts)));
        }
    }

    public function updateOne(array $data, int $id): bool
    {
        return DB::transaction(function () use ($data, $id): bool {
            $tenant = $this->tenantRepository->lifecycleTenant($id, lock: true);
            if (array_key_exists('is_active', $data) && (int) $data['is_active'] !== (int) $tenant->is_active) {
                throw new TenantLifecycleConflict('lifecycle_command_required');
            }
            unset($data['is_active']);

            return parent::updateOne($data, $id);
        });
    }

    public function updateWorkingHours(int $id, array $data)
    {
        $tenant = $this->tenantRepository->requireTenant($id);
        $this->workingHoursService->createOrUpdate($tenant, $data['working_days']);

        return $tenant;
    }

    /**
     * Replace the tenant's owner set. The demote/promote pair is executed
     * atomically by the owning TenantAdmin service (DATA-002) — this method
     * only verifies the tenant exists and delegates.
     */
    public function updateOwners(int $id, array $data): void
    {
        $tenant = $this->tenantRepository->requireTenant($id);

        $this->tenantAdminService->replaceOwners((int) $tenant->id, $data['owner_ids'] ?? []);
    }

    /**
     * Queue the tenants XLSX export on the `exports` queue (PERF-001) and
     * return a job identifier for status/download polling instead of
     * generating the workbook inline.
     */
    public function export(array $filters = [], int $chunkSize = 1000, ?int $requesterId = null): array
    {
        try {
            $estimatedCount = $this->tenantRepository->getTenantsCountForExport($filters);

            if ($estimatedCount === 0) {
                return [
                    'success' => false,
                    'message' => __('tenant::app.export.no_tenants_found'),
                    'data' => ['estimated_count' => 0],
                ];
            }

            $job = new TenantExportJob([
                'public_id' => Str::uuid()->toString(),
                'type' => TenantExportJobType::EXPORT->value,
                'status' => TenantExportJobStatus::QUEUED->value,
                'requester_id' => $requesterId,
                'filters_snapshot' => $filters,
                'requested_at' => now(),
            ]);
            $this->spreadsheets->enqueue($job);

            GenerateTenantsExportJob::dispatch($job->public_id);

            return [
                'success' => true,
                'message' => __('tenant::app.export.job_dispatched'),
                'data' => [
                    'job_id' => $job->public_id,
                    'status' => $job->status->name,
                    'estimated_count' => $estimatedCount,
                ],
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => __('tenant::app.export.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    /**
     * Retrieve the status (and, once completed, a download reference) of a
     * previously queued export/import-preview job. Scoped to the requesting
     * platform admin so no other admin can read a job that is not theirs.
     */
    public function showExportJob(string $publicId, ?int $requesterId, TenantExportJobType $expectedType = TenantExportJobType::EXPORT): array
    {
        $job = $this->spreadsheets->owned(TenantExportJob::class, $publicId, $requesterId);
        if ($job === null || $job->type !== $expectedType) {
            return [
                'success' => false,
                'message' => __('basemodule::app.not-found'),
                'errors' => [],
            ];
        }

        if ($job->status === TenantExportJobStatus::COMPLETED && $job->isExpired()) {
            return [
                'success' => false,
                'message' => __('tenant::app.export.job_expired'),
                'errors' => [],
            ];
        }

        $data = [
            'job_id' => $job->public_id,
            'status' => $job->status->name,
            'requested_at' => $job->requested_at,
            'completed_at' => $job->completed_at,
        ];

        if ($job->status === TenantExportJobStatus::COMPLETED) {
            $data['expires_at'] = $job->expires_at;
            $data[$job->type === TenantExportJobType::EXPORT ? 'row_count' : 'preview'] =
                $job->type === TenantExportJobType::EXPORT ? $job->row_count : $job->stats_snapshot;
        }

        if ($job->status === TenantExportJobStatus::FAILED) {
            $data['error'] = $job->error_message;
        }

        return [
            'success' => true,
            'message' => __('tenant::app.export.job_status_retrieved'),
            'data' => $data,
        ];
    }

    /**
     * Download a completed export job's workbook. Returns an error payload
     * (never a 404 leak) when the job is missing, unowned, unfinished, or expired.
     *
     * @return array{success: bool, message: string, errors?: array, disk?: string, path?: string, file_name?: string}
     */
    public function downloadExportJob(string $publicId, ?int $requesterId): array
    {
        $job = $this->spreadsheets->owned(TenantExportJob::class, $publicId, $requesterId);
        if ($job === null || $job->type !== TenantExportJobType::EXPORT) {
            return [
                'success' => false,
                'message' => __('basemodule::app.not-found'),
                'errors' => [],
            ];
        }

        if ($job->status !== TenantExportJobStatus::COMPLETED) {
            return [
                'success' => false,
                'message' => __('tenant::app.export.job_not_ready'),
                'errors' => [],
            ];
        }

        if ($job->isExpired() || ! Storage::disk($job->storage_disk)->exists($job->file_path)) {
            return [
                'success' => false,
                'message' => __('tenant::app.export.job_expired'),
                'errors' => [],
            ];
        }

        return [
            'success' => true,
            'message' => __('tenant::app.export.job_status_retrieved'),
            'disk' => $job->storage_disk,
            'path' => $job->file_path,
            'file_name' => 'tenants_export_'.$job->public_id.'.xlsx',
        ];
    }

    /**
     * Dispatch import tenants job.
     */
    public function import(UploadedFile $file, int $chunkSize = 500, ?int $tenantId = null, bool $override = true): array
    {
        try {
            $uploadResult = $this->validateAndUploadImportFile($file);
            if (! $uploadResult['success']) {
                return $uploadResult;
            }

            $filePath = $uploadResult['file_path'];
            $jobId = Str::uuid()->toString();
            ImportTenantsJob::dispatch($filePath, $chunkSize, $jobId, $override)->onQueue('imports');

            return [
                'success' => true,
                'message' => __('tenant::app.import.job_dispatched'),
                'data' => [
                    'job_id' => $jobId,
                    'file_name' => $file->getClientOriginalName(),
                    'file_size' => $this->formatBytes($file->getSize()),
                ],
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => __('tenant::app.import.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    /**
     * Queue the import dry-run preview on the `imports` queue (PERF-001)
     * instead of parsing the whole workbook inline, and return a job
     * identifier for status polling.
     */
    public function validateImport(UploadedFile $file, int $chunkSize = 500, ?int $tenantId = null, bool $override = true, ?int $requesterId = null): array
    {
        try {
            $uploadResult = $this->validateAndUploadImportFile($file);
            if (! $uploadResult['success']) {
                return $uploadResult;
            }

            $filePath = $uploadResult['file_path'];

            $job = new TenantExportJob([
                'public_id' => Str::uuid()->toString(),
                'type' => TenantExportJobType::IMPORT_PREVIEW->value,
                'status' => TenantExportJobStatus::QUEUED->value,
                'requester_id' => $requesterId,
                'requested_at' => now(),
            ]);
            $this->spreadsheets->enqueue($job);

            GenerateTenantsImportPreviewJob::dispatch($job->public_id, $filePath, $chunkSize, $override);

            return [
                'success' => true,
                'message' => __('tenant::app.import.preview_job_dispatched'),
                'data' => [
                    'job_id' => $job->public_id,
                    'status' => $job->status->name,
                    'file_name' => $file->getClientOriginalName(),
                    'file_size' => $this->formatBytes($file->getSize()),
                ],
            ];
        } catch (\Exception $e) {
            if (isset($filePath) && ! ($job->exists ?? false)) {
                Storage::disk('local')->delete($filePath);
            }

            return [
                'success' => false,
                'message' => __('tenant::app.import.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    // ── HandlesExcelImport configuration ──

    protected function importLangNamespace(): string
    {
        return 'tenant::app.import';
    }

    protected function importStorageDirectory(): string
    {
        return 'tenant_imports';
    }
}
