<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Services;

use App\Support\ApiPagination;
use App\Support\ImportPreviewResponse;
use App\Traits\HandlesExcelImport;
use App\Traits\UploadFileTrait;
use Exception;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Core\App\Contracts\WorkingHoursServiceInterface;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Contracts\TenantAdminServiceInterface;
use Modules\TenantAdmin\App\Enums\TenantAdminExportJobStatus;
use Modules\TenantAdmin\App\Enums\TenantAdminExportJobType;
use Modules\TenantAdmin\App\Enums\TenantRolePermissionType;
use Modules\TenantAdmin\App\Imports\TenantAdminsImportPreview;
use Modules\TenantAdmin\App\Jobs\ExportTenantAdminsJob;
use Modules\TenantAdmin\App\Jobs\GenerateTenantAdminsImportPreviewJob;
use Modules\TenantAdmin\App\Jobs\ImportTenantAdminsJob;
use Modules\TenantAdmin\App\Jobs\ImportTenantScopedAdminsJob;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantAdminExportJob;
use Modules\TenantAdmin\App\Repositories\TenantAdminRepository;

class TenantAdminService extends BaseService implements TenantAdminServiceInterface
{
    use HandlesExcelImport;
    use UploadFileTrait;

    public function __construct(
        private readonly TenantAdminRepository $tenantAdminRepository,
        private readonly WorkingHoursServiceInterface $workingHoursService,
        private readonly TenantStaffPolicy $staffPolicy,
        private readonly AuditLogServiceInterface $audit,
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->tenantAdminRepository;
    }

    public function notificationRecipients(int $tenantId, string $permission): Collection
    {
        return $this->tenantAdminRepository->activeAdminsForTenant($tenantId)->filter(fn ($admin) => $admin->hasPermission($permission))->values();
    }

    public function ownersForTenant(int $tenantId): Collection
    {
        return $this->tenantAdminRepository->ownersForTenant($tenantId);
    }

    public function listTenantAdmins(
        int $tenantId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        int $perPage = 15,
        array $withCount = []
    ): LengthAwarePaginator {
        return $this->tenantAdminRepository
            ->getAllTenantAdmins($tenantId, $filters, $with, $selected, $sortBy, $sortDirection, $withCount)
            ->paginate(ApiPagination::limit($perPage));
    }

    /**
     * Keys pulled out of the validated payload and written to tenant_admin_addresses.
     */
    private function addressFields(): array
    {
        return ['type', 'label', 'phone', 'address', 'latitude', 'longitude', 'city_id', 'state_id', 'country_id', 'postal_code'];
    }

    /**
     * Pull the `address` sub-array out of the payload, returning the remaining
     * admin-only data by reference and the address data by value.
     */
    private function extractAddressData(array &$data): array
    {
        $nested = is_array($data['address'] ?? null) ? $data['address'] : [];

        unset($data['address']);

        return array_intersect_key($nested, array_flip($this->addressFields()));
    }

    /** @throws Exception */
    public function createOne(array $data, ?TenantAdmin $actor = null, bool $includeRequestImage = true): TenantAdmin
    {
        $addressData = $this->extractAddressData($data);

        return DB::transaction(function () use ($data, $addressData, $actor, $includeRequestImage) {
            $tenantId = (int) $data['tenant_id'];
            $this->staffPolicy->lockTenants($tenantId);
            if ($actor !== null) {
                $actor = $this->staffPolicy->actor($tenantId, (int) $actor->id, 'tenant-admins.create');
            }
            $this->staffPolicy->assertCanAssign($actor, $tenantId, isset($data['role_id']) ? (int) $data['role_id'] : null);

            if (empty($data['username'])) {
                $data['username'] = $this->generateUniqueUsername($data['name'], (int) $data['tenant_id']);
            }
            $this->staffPolicy->assertIdentityChanges($tenantId, $data);

            if ($includeRequestImage && request()->hasFile('image')) {
                $data['image'] = $this->uploadFile(request()->file('image'), TenantAdmin::FILES_DIRECTORY.'/'.$tenantId);
            }

            $tenantAdmin = $this->tenantAdminRepository->createOne($data);

            if (! $tenantAdmin) {
                throw new Exception(__('basemodule::app.create-failed'));
            }

            if ($addressData !== []) {
                // Tenant isolation: tenant_id is copied from the owning admin,
                // never the request body, so an address row can never escape its tenant.
                $tenantAdmin->address()->create(array_merge(
                    ['tenant_id' => $tenantAdmin->tenant_id],
                    $addressData
                ));
            }

            if (isset($data['working_days']) && is_array($data['working_days'])) {
                $this->workingHoursService->createOrUpdate($tenantAdmin, $data['working_days']);
            }

            $this->audit->recordTransactional($tenantId, 'tenant_staff_created', $tenantAdmin, [
                'role_id' => $tenantAdmin->role_id,
            ], $actor ?? Auth::guard('admin-api')->user());

            return $tenantAdmin->fresh(['address']);
        });
    }

    /** @throws Exception */
    public function updateOne(array $data, int $id, ?int $tenantId = null): bool
    {
        // REQ-028-007: defense-in-depth — verify ownership even if the caller
        // skipped its own check. Null $tenantId = cross-tenant caller (Admin).
        $this->requireTenantOwnership($id, $tenantId);

        $addressData = $this->extractAddressData($data);

        return DB::transaction(function () use ($data, $addressData, $id, $tenantId) {
            $tenantAdmin = $this->lockedStaff($id, $tenantId);
            $actor = $this->mutationActor($tenantId, 'tenant-admins.update');
            $this->staffPolicy->assertCanManage($actor, $tenantAdmin);
            if (isset($data['tenant_id']) && (int) $data['tenant_id'] !== (int) $tenantAdmin->tenant_id) {
                throw ValidationException::withMessages(['tenant_id' => __('tenantadmin::app.staff.account-tenant-immutable')]);
            }
            foreach (['username', 'is_active', 'blocked'] as $field) {
                if (($data[$field] ?? null) === null) {
                    unset($data[$field]);
                }
            }
            $this->staffPolicy->assertIdentityChanges((int) $tenantAdmin->tenant_id, $data, $tenantAdmin);
            if (array_key_exists('role_id', $data)) {
                $roleId = $data['role_id'] === null ? null : (int) $data['role_id'];
                $this->staffPolicy->assertCanAssign($actor, (int) $tenantAdmin->tenant_id, $roleId);
                if ($tenantAdmin->is_owner && $roleId !== (int) $tenantAdmin->role_id) {
                    throw new AuthorizationException;
                }
            }
            if ((isset($data['is_active']) && ! (bool) $data['is_active']) || ! empty($data['blocked'])) {
                $this->staffPolicy->assertOwnerCanLeave($tenantAdmin);
            }

            if (empty($data['password'])) {
                unset($data['password']);
            }
            if (array_key_exists('email', $data) && $data['email'] !== $tenantAdmin->email) {
                $data['email_verified_at'] = null;
                $tenantAdmin->otps()->delete();
            }
            if (array_key_exists('phone', $data) && $data['phone'] !== $tenantAdmin->phone) {
                $data['phone_verified_at'] = null;
                $tenantAdmin->otps()->delete();
            }

            if (request()->hasFile('image')) {
                if ($tenantAdmin->image) {
                    DB::afterCommit(fn () => $this->deleteFile($tenantAdmin->image));
                }
                $data['image'] = $this->uploadFile(request()->file('image'), TenantAdmin::FILES_DIRECTORY.'/'.$tenantAdmin->tenant_id);
            }

            if (isset($data['working_days']) && is_array($data['working_days'])) {
                $this->workingHoursService->createOrUpdate($tenantAdmin, $data['working_days']);
            }

            $updated = $this->tenantAdminRepository->updateOne($data, $id);

            if (! $updated) {
                throw new Exception(__('basemodule::app.update-failed'));
            }

            if ($addressData !== []) {
                $tenantAdmin->address()->updateOrCreate(
                    ['admin_id' => $tenantAdmin->id],
                    array_merge(['tenant_id' => $tenantAdmin->tenant_id], $addressData)
                );
            }

            $this->audit->recordTransactional((int) $tenantAdmin->tenant_id, 'tenant_staff_updated', $tenantAdmin, [
                'role_id' => $data['role_id'] ?? $tenantAdmin->role_id,
                'is_active' => (bool) ($data['is_active'] ?? $tenantAdmin->is_active),
                'blocked' => (bool) ($data['blocked'] ?? $tenantAdmin->blocked),
                'password_changed' => isset($data['password']),
            ], $actor ?? Auth::guard('admin-api')->user());

            return true;
        });
    }

    /** @throws Exception */
    public function deleteOne(int $id, ?int $tenantId = null): bool
    {
        // REQ-028-007: defense-in-depth ownership check.
        $this->requireTenantOwnership($id, $tenantId);

        return DB::transaction(function () use ($id, $tenantId) {
            $tenantAdmin = $this->lockedStaff($id, $tenantId);
            $actor = $this->mutationActor($tenantId, 'tenant-admins.destroy');
            $this->staffPolicy->assertCanManage($actor, $tenantAdmin);
            $this->staffPolicy->assertOwnerCanLeave($tenantAdmin);

            if ($tenantAdmin->image) {
                DB::afterCommit(fn () => $this->deleteFile($tenantAdmin->image));
            }

            $deleted = $this->tenantAdminRepository->deleteOne($id);

            if (! $deleted) {
                throw new Exception(__('basemodule::app.delete-failed'));
            }

            $this->audit->recordTransactional((int) $tenantAdmin->tenant_id, 'tenant_staff_deleted', $tenantAdmin, [], $actor ?? Auth::guard('admin-api')->user());

            return true;
        });
    }

    public function setTenantAdminFcmToken(array $data): mixed
    {
        return $this->tenantAdminRepository->setTenantAdminFcmToken($data);
    }

    public function deactivateAdmin(int $id, ?int $tenantId = null): bool
    {
        return $this->setActivation($id, $tenantId, false);
    }

    public function replaceOwners(int $tenantId, array $ownerIds): void
    {
        if (count($ownerIds) !== 1) {
            throw ValidationException::withMessages(['owner_ids' => __('tenantadmin::app.staff.single-owner')]);
        }

        $actor = Auth::getDefaultDriver() === 'tenant-api' ? Auth::guard('tenant-api')->user() : null;
        if (Auth::getDefaultDriver() === 'tenant-api' && ! $actor instanceof TenantAdmin) {
            throw new AuthorizationException;
        }

        $this->changeOwner($tenantId, (int) reset($ownerIds), $actor, null);
    }

    public function transferOwnership(int $tenantId, int $newOwnerId, string $reason, TenantAdmin $actor): void
    {
        $this->changeOwner($tenantId, $newOwnerId, $actor, $reason);
    }

    private function changeOwner(int $tenantId, int $newOwnerId, ?TenantAdmin $actor, ?string $reason): void
    {
        DB::transaction(function () use ($tenantId, $newOwnerId, $actor, $reason): void {
            $this->staffPolicy->lockTenants($tenantId);
            if ($actor !== null) {
                $actor = $this->staffPolicy->actor($tenantId, (int) $actor->id, 'my-tenant-management.update-owners');
                if (! $actor->is_owner) {
                    throw new AuthorizationException;
                }
            }

            $tenant = Tenant::withoutActiveScope()->findOrFail($tenantId);
            $newOwner = TenantAdmin::query()->where('tenant_id', $tenantId)->eligible()
                ->where('branch_access_restricted', 0)->with('role')->find($newOwnerId);
            if ($newOwner?->role?->permission_type !== TenantRolePermissionType::ALL) {
                $field = $reason === null ? 'owner_ids' : 'admin_id';
                throw ValidationException::withMessages([$field => __('tenantadmin::app.staff.owner-must-be-eligible')]);
            }

            $previousOwners = TenantAdmin::query()->where('tenant_id', $tenantId)->where('is_owner', 1)
                ->orderBy('id')->pluck('id')->map(fn ($id): int => (int) $id)->all();
            if ($previousOwners === [$newOwnerId]) {
                return;
            }

            $this->tenantAdminRepository->clearOwners($tenantId);
            $this->tenantAdminRepository->setOwners($tenantId, [$newOwnerId]);
            $this->audit->recordTransactional($tenantId, 'tenant_ownership_transferred', $tenant, [
                'previous_owner_ids' => $previousOwners,
                'owner_id' => $newOwnerId,
                'reason' => $reason,
            ], $actor ?? Auth::guard('admin-api')->user());
        });
    }

    public function toggleIsActive(int $id, ?int $tenantId = null): bool
    {
        return $this->setActivation($id, $tenantId, null);
    }

    public function restoreTenantAdminAccount(int $id, ?int $tenantId = null): mixed
    {
        return DB::transaction(function () use ($id, $tenantId): TenantAdmin {
            $admin = $this->lockedStaff($id, $tenantId);
            $actor = $this->mutationActor($tenantId, 'tenant-admins.update');
            $this->staffPolicy->assertCanManage($actor, $admin);
            $restored = $this->tenantAdminRepository->restoreTenantAdminAccount($id);
            $this->audit->recordTransactional((int) $admin->tenant_id, 'tenant_staff_restored', $admin, [], $actor ?? Auth::guard('admin-api')->user());

            return $restored;
        });
    }

    public function deleteOwnAccount(TenantAdmin $actor): bool
    {
        return DB::transaction(function () use ($actor): bool {
            $admin = $this->lockedStaff((int) $actor->id, (int) $actor->tenant_id);
            $this->staffPolicy->assertOwnerCanLeave($admin);
            $deleted = $this->tenantAdminRepository->deleteTenantAdminAccount((int) $admin->id);
            if ($deleted) {
                $this->audit->recordTransactional((int) $admin->tenant_id, 'tenant_staff_self_removed', $admin, [], $admin);
            }

            return $deleted;
        });
    }

    private function setActivation(int $id, ?int $tenantId, ?bool $active): bool
    {
        return DB::transaction(function () use ($id, $tenantId, $active): bool {
            $admin = $this->lockedStaff($id, $tenantId);
            $actor = $this->mutationActor($tenantId, 'tenant-admins.destroy');
            $this->staffPolicy->assertCanManage($actor, $admin);
            $active ??= ! $admin->is_active;
            if (! $active) {
                $this->staffPolicy->assertOwnerCanLeave($admin);
            }
            $updated = $admin->update(['is_active' => $active]);
            if ($updated) {
                $this->audit->recordTransactional((int) $admin->tenant_id, $active ? 'tenant_staff_activated' : 'tenant_staff_deactivated', $admin, [], $actor ?? Auth::guard('admin-api')->user());
            }

            return $updated;
        });
    }

    private function lockedStaff(int $id, ?int $tenantId): TenantAdmin
    {
        $tenantId ??= (int) $this->tenantAdminRepository->findOrFail($id)->tenant_id;
        $this->staffPolicy->lockTenants($tenantId);

        return TenantAdmin::query()->where('tenant_id', $tenantId)->lockForUpdate()->findOrFail($id);
    }

    private function mutationActor(?int $tenantId, string $permission): ?TenantAdmin
    {
        if ($tenantId === null) {
            return null;
        }

        return $this->staffPolicy->actor($tenantId, (int) Auth::guard('tenant-api')->id(), $permission);
    }

    /**
     * REQ-028-007: verify the admin belongs to the acting tenant. Throws a
     * "not found" message (mapped to 404 by the controller) when the id is
     * absent or belongs to another tenant — cross-tenant existence is never
     * enumerable (Constitution Principle I). A null $tenantId skips the check
     * (Platform Admin is cross-tenant by design).
     *
     * @throws Exception
     */
    private function requireTenantOwnership(int $id, ?int $tenantId): void
    {
        if ($tenantId === null) {
            return;
        }

        $tenantAdmin = $this->tenantAdminRepository->getOneById($id);
        if (! $tenantAdmin || (int) $tenantAdmin->tenant_id !== (int) $tenantId) {
            throw new Exception(__('basemodule::app.not-found'));
        }
    }

    public function export(array $filters = [], int $chunkSize = 1000, ?int $requesterId = null, string $requesterGuard = 'admin-api'): array
    {
        try {
            $estimatedCount = $this->tenantAdminRepository->getTenantAdminsCountForExport($filters);

            if ($estimatedCount === 0) {
                return [
                    'success' => false,
                    'message' => __('tenantadmin::app.export.no_tenant_admins_found'),
                    'data' => ['estimated_count' => 0],
                ];
            }

            $job = TenantAdminExportJob::create([
                'public_id' => Str::uuid()->toString(),
                'type' => TenantAdminExportJobType::EXPORT->value,
                'status' => TenantAdminExportJobStatus::QUEUED->value,
                'requester_guard' => $requesterGuard,
                'requester_id' => $requesterId,
                'tenant_id' => isset($filters['tenantId']) ? (int) $filters['tenantId'] : null,
                'filters_snapshot' => $filters,
                'requested_at' => now(),
            ]);

            ExportTenantAdminsJob::dispatch($job->public_id);

            return [
                'success' => true,
                'message' => __('tenantadmin::app.export.job_dispatched'),
                'data' => [
                    'job_id' => $job->public_id,
                    'status' => $job->status->name,
                    'estimated_count' => $estimatedCount,
                ],
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => __('tenantadmin::app.export.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    /**
     * Scoped to the requesting (guard, id) pair; when $tenantId is given the
     * job must also belong to that tenant, so the tenant surface answers
     * not-found for another tenant's job (Principle I).
     */
    public function showExportJob(string $publicId, ?int $requesterId, string $requesterGuard = 'admin-api', ?int $tenantId = null): array
    {
        $job = $this->findOwnedExportJob($publicId, $requesterId, $requesterGuard, $tenantId);
        if ($job === null) {
            return [
                'success' => false,
                'message' => __('basemodule::app.not-found'),
                'errors' => [],
            ];
        }

        if ($job->status === TenantAdminExportJobStatus::COMPLETED && $job->isExpired()) {
            $this->expireExportJob($job);
        }

        $data = [
            'job_id' => $job->public_id,
            'status' => $job->status->name,
            'requested_at' => $job->requested_at,
            'completed_at' => $job->completed_at,
        ];

        if ($job->status === TenantAdminExportJobStatus::COMPLETED) {
            $data['expires_at'] = $job->expires_at;
            $data[$job->type === TenantAdminExportJobType::EXPORT ? 'row_count' : 'preview'] =
                $job->type === TenantAdminExportJobType::EXPORT ? $job->row_count : $job->stats_snapshot;
        }

        if ($job->status === TenantAdminExportJobStatus::EXPIRED) {
            $data['expires_at'] = $job->expires_at;
        }

        if ($job->status === TenantAdminExportJobStatus::FAILED) {
            $data['error'] = $job->error_message;
        }

        return [
            'success' => true,
            'message' => __('tenantadmin::app.export.job_status_retrieved'),
            'data' => $data,
        ];
    }

    public function downloadExportJob(string $publicId, ?int $requesterId, string $requesterGuard = 'admin-api', ?int $tenantId = null): array
    {
        $job = $this->findOwnedExportJob($publicId, $requesterId, $requesterGuard, $tenantId);
        if ($job === null || $job->type !== TenantAdminExportJobType::EXPORT) {
            return [
                'success' => false,
                'message' => __('basemodule::app.not-found'),
                'errors' => [],
            ];
        }

        if ($job->status === TenantAdminExportJobStatus::EXPIRED
            || ($job->status === TenantAdminExportJobStatus::COMPLETED && $job->isExpired())) {
            $this->expireExportJob($job);

            return [
                'success' => false,
                'message' => __('tenantadmin::app.export.job_expired'),
                'errors' => [],
            ];
        }

        if ($job->status !== TenantAdminExportJobStatus::COMPLETED) {
            return [
                'success' => false,
                'message' => __('tenantadmin::app.export.job_not_ready'),
                'errors' => [],
            ];
        }

        if ($job->storage_disk === null
            || $job->file_path === null
            || ! Storage::disk($job->storage_disk)->exists($job->file_path)) {
            return [
                'success' => false,
                'message' => __('tenantadmin::app.export.job_expired'),
                'errors' => [],
            ];
        }

        return [
            'success' => true,
            'message' => __('tenantadmin::app.export.job_status_retrieved'),
            'disk' => $job->storage_disk,
            'path' => $job->file_path,
            'file_name' => 'tenant_admins_export_'.$job->public_id.'.xlsx',
        ];
    }

    private function findOwnedExportJob(string $publicId, ?int $requesterId, string $requesterGuard = 'admin-api', ?int $tenantId = null): ?TenantAdminExportJob
    {
        $job = TenantAdminExportJob::query()->where('public_id', $publicId)->first();
        if ($job === null || ! $job->belongsToRequester($requesterId, $requesterGuard)) {
            return null;
        }

        if ($tenantId !== null && ! $job->belongsToTenant($tenantId)) {
            return null;
        }

        return $job;
    }

    private function expireExportJob(TenantAdminExportJob $job): void
    {
        if ($job->file_path !== null && $job->storage_disk !== null) {
            Storage::disk($job->storage_disk)->delete($job->file_path);
        }

        $job->update([
            'status' => TenantAdminExportJobStatus::EXPIRED->value,
            'file_path' => null,
        ]);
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
            // ARCH-001: explicit onQueue('imports') at every dispatch site, in
            // addition to the job classes' own $queue property, so nothing here
            // can silently fall back to `default`.
            if ($tenantId === null) {
                ImportTenantAdminsJob::dispatch($filePath, $chunkSize, $jobId, $override, (int) Auth::guard('admin-api')->id())->onQueue('imports');
            } else {
                $actorId = Auth::guard('tenant-api')->id();
                ImportTenantScopedAdminsJob::dispatch(
                    $filePath, $chunkSize, $jobId, $tenantId, $override,
                    tenantActorId: $actorId === null ? null : (int) $actorId,
                )->onQueue('imports');
            }

            return [
                'success' => true,
                'message' => __('tenantadmin::app.import.job_dispatched'),
                'data' => [
                    'job_id' => $jobId,
                    'file_name' => $file->getClientOriginalName(),
                    'file_size' => $this->formatBytes($file->getSize()),
                ],
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => __('tenantadmin::app.import.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    public function validateImport(
        UploadedFile $file,
        int $chunkSize = 500,
        ?int $tenantId = null,
        bool $override = true,
        ?int $requesterId = null
    ): array {
        try {
            $uploadResult = $this->validateAndUploadImportFile($file);
            if (! $uploadResult['success']) {
                return $uploadResult;
            }

            $filePath = $uploadResult['file_path'];

            if ($requesterId !== null) {
                $job = TenantAdminExportJob::create([
                    'public_id' => Str::uuid()->toString(),
                    'type' => TenantAdminExportJobType::IMPORT_PREVIEW->value,
                    'status' => TenantAdminExportJobStatus::QUEUED->value,
                    'requester_id' => $requesterId,
                    'requested_at' => now(),
                ]);

                GenerateTenantAdminsImportPreviewJob::dispatch(
                    $job->public_id,
                    $filePath,
                    $chunkSize,
                    $tenantId,
                    $override,
                );

                return [
                    'success' => true,
                    'message' => __('tenantadmin::app.import.preview_job_dispatched'),
                    'data' => [
                        'job_id' => $job->public_id,
                        'status' => $job->status->name,
                        'file_name' => $file->getClientOriginalName(),
                        'file_size' => $this->formatBytes($file->getSize()),
                    ],
                ];
            }

            try {
                $import = new TenantAdminsImportPreview($chunkSize, $tenantId, $override, $tenantId === null ? null : (int) Auth::guard('tenant-api')->id());
                Excel::import($import, $filePath, 'local');

                return [
                    'success' => true,
                    'message' => __('tenantadmin::app.import.preview_completed'),
                    'data' => ImportPreviewResponse::fromImportStats($import->getStats()),
                ];
            } finally {
                Storage::disk('local')->delete($filePath);
            }
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => __('tenantadmin::app.import.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    private function generateUniqueUsername(string $name, int $tenantId): string
    {
        $baseUsername = strtolower(preg_replace('/[^a-zA-Z0-9\s]/', '', $name));
        $baseUsername = preg_replace('/\s+/', '_', trim($baseUsername));

        if (strlen($baseUsername) < 6) {
            $baseUsername .= '_tenant_admin';
        }

        $baseUsername = substr($baseUsername, 0, 250);
        $username = $baseUsername;
        $counter = 1;

        while ($this->tenantAdminRepository->identityMatches($username, $tenantId)->exists()) {
            $suffix = '_'.$counter;
            $username = substr($baseUsername, 0, 255 - strlen($suffix)).$suffix;
            $counter++;
        }

        return $username;
    }

    // ── HandlesExcelImport configuration ──

    protected function importLangNamespace(): string
    {
        return 'tenantadmin::app.import';
    }

    protected function importStorageDirectory(): string
    {
        return 'tenant_admin_imports';
    }
}
