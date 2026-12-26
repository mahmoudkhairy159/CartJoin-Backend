<?php

declare(strict_types=1);

namespace Modules\Admin\App\Services;

use App\Traits\HandlesExcelImport;
use App\Traits\UploadFileTrait;
use Exception;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Admin\App\Contracts\AdminRepositoryInterface;
use Modules\Admin\App\Contracts\AdminServiceInterface;
use Modules\Admin\App\Contracts\RoleRepositoryInterface;
use Modules\Admin\App\Enums\AdminExportJobStatus;
use Modules\Admin\App\Enums\AdminExportJobType;
use Modules\Admin\App\Exceptions\AdminPrivilegeDeniedException;
use Modules\Admin\App\Jobs\GenerateAdminsExportJob;
use Modules\Admin\App\Jobs\GenerateAdminsImportPreviewJob;
use Modules\Admin\App\Jobs\ImportAdminsJob;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\AdminExportJob;
use Modules\BaseModule\App\Contracts\PlatformSpreadsheetJobRepositoryInterface;
use Modules\BaseModule\App\Services\BaseService;

class AdminService extends BaseService implements AdminServiceInterface
{
    use HandlesExcelImport;
    use UploadFileTrait;

    public function __construct(
        private readonly RoleRepositoryInterface $roles,

        private readonly PlatformSpreadsheetJobRepositoryInterface $spreadsheets,

        private readonly AdminRepositoryInterface $adminRepository,
        private readonly AdminPrivilegePolicy $privilegePolicy,
    ) {}

    protected function getRepository(): AdminRepositoryInterface
    {
        return $this->adminRepository;
    }

    private function actor(): ?Admin
    {
        $user = Auth::guard('admin-api')->user();

        return $user instanceof Admin ? $user : null;
    }

    public function createOne(array $data): Model
    {
        $role = $this->roles->requireRole((int) $data['role_id']);
        $this->privilegePolicy->assertCanAssignRole($this->actor(), $role);

        return parent::createOne($data);
    }

    public function updateOne(array $data, int $id): bool
    {
        /** @var Admin $target */
        $target = $this->findOneById($id, ['role']);
        $this->privilegePolicy->assertCanUpdateAdmin($this->actor(), $target, $data);

        return parent::updateOne($data, $id);
    }

    public function deleteOne(int $id): bool
    {
        /** @var Admin $target */
        $target = $this->findOneById($id, ['role']);
        $this->privilegePolicy->assertCanDeleteAdmin($this->actor(), $target);

        return parent::deleteOne($id);
    }

    /**
     * Deactivate an admin (idempotent): always targets is_active = 0.
     *
     * Returns `changed: false` when the admin was already inactive, so the
     * controller can distinguish a no-op retry from a real state change. This
     * makes the deactivate route safe to retry/double-click without risking an
     * accidental reactivation (BUG-002).
     *
     * SEC-002/SEC-003: service-level privilege checks run before the mutation.
     *
     * @return array{changed: bool, admin: Admin}
     */
    public function deactivateAdmin(int $adminId): array
    {
        /** @var Admin $admin */
        $admin = $this->findOneById($adminId, ['role']);
        $this->privilegePolicy->assertCanChangeStatus($this->actor(), $admin);

        $admin = $this->adminRepository->deactivateAdmin($adminId);

        return [
            'changed' => $admin->wasChanged('is_active'),
            'admin' => $admin,
        ];
    }

    /**
     * Reactivate an admin (idempotent): always targets is_active = 1.
     *
     * The symmetric counterpart to deactivateAdmin(). Distinct route + permission
     * so reactivation can never occur through the deactivate route (BUG-002).
     *
     * @return array{changed: bool, admin: Admin}
     */
    public function reactivateAdmin(int $adminId): array
    {
        /** @var Admin $admin */
        $admin = $this->findOneById($adminId, ['role']);
        $this->privilegePolicy->assertCanMutateAdmin($this->actor(), $admin);

        if ($this->actor() !== null && (int) $this->actor()->id === (int) $admin->id) {
            throw new AdminPrivilegeDeniedException(__('admin::app.admins.cannot-change-own-status'));
        }

        $admin = $this->adminRepository->reactivateAdmin($adminId);

        return [
            'changed' => $admin->wasChanged('is_active'),
            'admin' => $admin,
        ];
    }

    /**
     * Toggle an admin's is_active flag (1 ⇄ 0). NOT idempotent.
     *
     * Distinct, honestly named endpoint (POST /{id}/toggle-status) — this is
     * not the deactivate route, so it does not undermine BUG-002's idempotency
     * contract. Returns the resulting is_active value so the controller can
     * report which state the admin landed in.
     */
    public function toggleIsActive(int $adminId): array
    {
        /** @var Admin $admin */
        $admin = $this->findOneById($adminId, ['role']);

        if ((int) $admin->is_active === 1) {
            $this->privilegePolicy->assertCanChangeStatus($this->actor(), $admin);
        } else {
            $this->privilegePolicy->assertCanMutateAdmin($this->actor(), $admin);
            if ($this->actor() !== null && (int) $this->actor()->id === (int) $admin->id) {
                throw new AdminPrivilegeDeniedException(__('admin::app.admins.cannot-change-own-status'));
            }
        }

        $admin = $this->adminRepository->toggleIsActive($adminId);

        return [
            'is_active' => (int) $admin->is_active,
            'admin' => $admin,
        ];
    }

    public function findByEmail(string $email): ?Admin
    {
        return $this->adminRepository->findByEmail($email);
    }

    public function block(int $adminId): bool
    {
        /** @var Admin $admin */
        $admin = $this->findOneById($adminId, ['role']);
        $this->privilegePolicy->assertCanChangeStatus($this->actor(), $admin);

        return $this->adminRepository->block($adminId);
    }

    // ── Export / Import (BaseServiceInterface overrides) ──

    /**
     * Queue the admins XLSX export on the `exports` queue (PERF-001) and
     * return a job identifier for status/download polling instead of
     * generating the workbook inline.
     */
    public function export(array $filters = [], int $chunkSize = 1000, ?int $requesterId = null): array
    {
        try {
            $estimatedCount = $this->adminRepository->getAdminsCountForExport($filters);

            if ($estimatedCount === 0) {
                return [
                    'success' => false,
                    'message' => __('admin::app.export.no_admins_found'),
                    'data' => ['estimated_count' => 0],
                ];
            }

            $job = new AdminExportJob([
                'public_id' => Str::uuid()->toString(),
                'type' => AdminExportJobType::EXPORT->value,
                'status' => AdminExportJobStatus::QUEUED->value,
                'requester_id' => $requesterId,
                'filters_snapshot' => $filters,
                'requested_at' => now(),
            ]);
            $this->spreadsheets->enqueue($job);

            GenerateAdminsExportJob::dispatch($job->public_id);

            return [
                'success' => true,
                'message' => __('admin::app.export.job_dispatched'),
                'data' => [
                    'job_id' => $job->public_id,
                    'status' => $job->status->name,
                    'estimated_count' => $estimatedCount,
                ],
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => __('admin::app.export.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    /**
     * Retrieve the status (and, once completed, a download reference) of a
     * previously queued export/import-preview job. Scoped to the requesting
     * platform admin so no other admin can read a job that is not theirs.
     */
    public function showExportJob(string $publicId, ?int $requesterId, AdminExportJobType $expectedType = AdminExportJobType::EXPORT): array
    {
        $job = $this->spreadsheets->owned(AdminExportJob::class, $publicId, $requesterId);
        if ($job === null || $job->type !== $expectedType) {
            return [
                'success' => false,
                'message' => __('basemodule::app.not-found'),
                'errors' => [],
            ];
        }

        if ($job->status === AdminExportJobStatus::COMPLETED && $job->isExpired()) {
            return [
                'success' => false,
                'message' => __('admin::app.export.job_expired'),
                'errors' => [],
            ];
        }

        $data = [
            'job_id' => $job->public_id,
            'status' => $job->status->name,
            'requested_at' => $job->requested_at,
            'completed_at' => $job->completed_at,
        ];

        if ($job->status === AdminExportJobStatus::COMPLETED) {
            $data['expires_at'] = $job->expires_at;
            $data[$job->type === AdminExportJobType::EXPORT ? 'row_count' : 'preview'] =
                $job->type === AdminExportJobType::EXPORT ? $job->row_count : $job->stats_snapshot;
        }

        if ($job->status === AdminExportJobStatus::FAILED) {
            $data['error'] = $job->error_message;
        }

        return [
            'success' => true,
            'message' => __('admin::app.export.job_status_retrieved'),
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
        $job = $this->spreadsheets->owned(AdminExportJob::class, $publicId, $requesterId);
        if ($job === null || $job->type !== AdminExportJobType::EXPORT) {
            return [
                'success' => false,
                'message' => __('basemodule::app.not-found'),
                'errors' => [],
            ];
        }

        if ($job->status !== AdminExportJobStatus::COMPLETED) {
            return [
                'success' => false,
                'message' => __('admin::app.export.job_not_ready'),
                'errors' => [],
            ];
        }

        if ($job->isExpired() || ! Storage::disk($job->storage_disk)->exists($job->file_path)) {
            return [
                'success' => false,
                'message' => __('admin::app.export.job_expired'),
                'errors' => [],
            ];
        }

        return [
            'success' => true,
            'message' => __('admin::app.export.job_status_retrieved'),
            'disk' => $job->storage_disk,
            'path' => $job->file_path,
            'file_name' => 'admins_export_'.$job->public_id.'.xlsx',
        ];
    }

    public function import(UploadedFile $file, int $chunkSize = 500, ?int $tenantId = null, bool $override = true): array
    {
        try {
            $uploadResult = $this->validateAndUploadImportFile($file);
            if (! $uploadResult['success']) {
                return $uploadResult;
            }

            $filePath = $uploadResult['file_path'];
            $jobId = Str::uuid()->toString();
            $actorAdminId = $this->actor()?->id;
            // REQ-025-002: route bulk imports onto the dedicated `imports`
            // queue (per documentation/ai-context.md's named-queue convention)
            // so they don't compete with default-queue jobs.
            ImportAdminsJob::dispatch($filePath, $chunkSize, $jobId, $override, $actorAdminId)->onQueue('imports');

            return [
                'success' => true,
                'message' => __('admin::app.import.job_dispatched'),
                'data' => [
                    'job_id' => $jobId,
                    'file_name' => $file->getClientOriginalName(),
                    'file_size' => $this->formatBytes($file->getSize()),
                ],
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => __('admin::app.import.failed_to_start'),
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

            $job = new AdminExportJob([
                'public_id' => Str::uuid()->toString(),
                'type' => AdminExportJobType::IMPORT_PREVIEW->value,
                'status' => AdminExportJobStatus::QUEUED->value,
                'requester_id' => $requesterId,
                'requested_at' => now(),
            ]);
            $this->spreadsheets->enqueue($job);

            GenerateAdminsImportPreviewJob::dispatch($job->public_id, $filePath, $chunkSize, $override);

            return [
                'success' => true,
                'message' => __('admin::app.import.preview_job_dispatched'),
                'data' => [
                    'job_id' => $job->public_id,
                    'status' => $job->status->name,
                    'file_name' => $file->getClientOriginalName(),
                    'file_size' => $this->formatBytes($file->getSize()),
                ],
            ];
        } catch (Exception $e) {
            if (isset($filePath) && ! ($job->exists ?? false)) {
                Storage::disk('local')->delete($filePath);
            }

            return [
                'success' => false,
                'message' => __('admin::app.import.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    // ── HandlesExcelImport configuration ──

    protected function importLangNamespace(): string
    {
        return 'admin::app.import';
    }

    protected function importStorageDirectory(): string
    {
        return 'admin_imports';
    }
}
