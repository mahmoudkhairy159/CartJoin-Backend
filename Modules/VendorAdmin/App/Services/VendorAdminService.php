<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Services;

use App\Support\ApiPagination;
use App\Support\ImportPreviewResponse;
use App\Traits\HandlesExcelImport;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\VendorAdmin\App\Contracts\VendorAdminServiceInterface;
use Modules\VendorAdmin\App\Exceptions\VendorAdminPrivilegeDeniedException;
use Modules\VendorAdmin\App\Imports\VendorAdminsImportPreview;
use Modules\VendorAdmin\App\Jobs\ImportVendorAdminsJob;
use Modules\VendorAdmin\App\Jobs\ImportVendorScopedAdminsJob;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorRole;
use Modules\VendorAdmin\App\Repositories\VendorAdminRepository;

class VendorAdminService extends BaseService implements VendorAdminServiceInterface
{
    use HandlesExcelImport;

    public function __construct(
        private readonly VendorAdminRepository $vendorAdminRepository,
        private readonly VendorAdminPrivilegePolicy $privilegePolicy
    ) {
        $this->model = new VendorAdmin;
    }

    protected function getRepository(): CustomBaseRepository
    {
        return $this->vendorAdminRepository;
    }

    public function listVendorAdmins(
        int $vendorId,
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        int $perPage = 15,
        array $withCount = []
    ): LengthAwarePaginator {
        return $this->vendorAdminRepository
            ->getAllVendorAdmins($vendorId, $filters, $with, $selected, $sortBy, $sortDirection, $withCount)
            ->paginate(ApiPagination::limit($perPage));
    }

    /**
     * Keys pulled out of the validated payload and written to the 1:1
     * vendor_admin_profile row.
     */
    private function profileFields(): array
    {
        return ['preferred_locale', 'bio', 'preferences', 'additional_information', 'date_of_birth', 'gender', 'nationality', 'national_id'];
    }

    /**
     * Keys pulled out of the validated payload and written to the 1:1
     * vendor_admin_address row.
     */
    private function addressFields(): array
    {
        return ['type', 'label', 'phone', 'address', 'latitude', 'longitude', 'city_id', 'state_id', 'country_id', 'postal_code'];
    }

    /**
     * Pull the `profile` sub-array out of the payload, returning the remaining
     * admin-only data by reference and the profile data by value.
     */
    private function extractProfileData(array &$data): array
    {
        $nested = is_array($data['profile'] ?? null) ? $data['profile'] : [];

        unset($data['profile']);

        return array_intersect_key($nested, array_flip($this->profileFields()));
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

    /**
     * Create a vendor admin together with its optional 1:1 profile and address,
     * all inside a single transaction. The model hashes the password via mutator.
     *
     * @throws Exception
     */
    public function createOne(array $data, ?VendorAdmin $actor = null): Model
    {
        $profileData = $this->extractProfileData($data);
        $addressData = $this->extractAddressData($data);

        return DB::transaction(function () use ($data, $profileData, $addressData, $actor) {
            $vendorId = (int) ($actor?->vendor_id ?? $data['vendor_id']);
            $this->privilegePolicy->lockVendors($vendorId);
            $data['vendor_id'] = $vendorId;
            $this->assertRoleOwnership($vendorId, $data['role_id'] ?? null);
            if ($actor !== null) {
                $actor = $this->privilegePolicy->currentActor((int) $actor->id, $vendorId, 'vendor-staff.create');
                $this->privilegePolicy->assertCanCreateStaff($actor, $data);
            }

            $vendorAdmin = $this->vendorAdminRepository->createOne($data);

            if (! $vendorAdmin) {
                throw new Exception(__('basemodule::app.create-failed'));
            }

            if ($profileData !== []) {
                $vendorAdmin->profile()->create($profileData);
            }

            if ($addressData !== []) {
                // Vendor isolation: vendor_id is copied from the owning admin,
                // never the request body, so an address row can never escape its vendor.
                $vendorAdmin->address()->create(array_merge(
                    ['vendor_id' => $vendorAdmin->vendor_id],
                    $addressData
                ));
            }

            $this->audit('created', $vendorAdmin, [], $actor);

            return $vendorAdmin->fresh(['profile', 'address']);
        });
    }

    /**
     * @throws Exception
     */
    public function updateOne(array $data, int $id, ?VendorAdmin $actor = null): bool
    {
        $profileData = $this->extractProfileData($data);
        $addressData = $this->extractAddressData($data);
        $originalVendorId = (int) $this->vendorAdminRepository->findOrFail($id)->vendor_id;

        return DB::transaction(function () use ($data, $profileData, $addressData, $id, $actor, $originalVendorId) {
            $targetVendorId = (int) ($actor?->vendor_id ?? $data['vendor_id'] ?? $originalVendorId);
            $this->privilegePolicy->lockVendors($originalVendorId, $targetVendorId);
            $vendorAdmin = $this->lockedStaff($id, $originalVendorId, $actor);
            $before = $this->accessState($vendorAdmin);

            if ($actor !== null) {
                unset($data['vendor_id']);
                $actor = $this->privilegePolicy->currentActor((int) $actor->id, $originalVendorId, 'vendor-staff.update');
                $this->privilegePolicy->assertCanUpdateStaff($actor, $vendorAdmin, $data);
            }

            // An empty/null password means "leave unchanged".
            if (empty($data['password'])) {
                unset($data['password']);
            }

            // TENANCY-002: a vendor reassignment that does not also submit a
            // new (already vendor-correlated, per FormRequest) role_id would
            // otherwise leave the staff row pointing at a role owned by the
            // previous vendor. Clear it instead of silently preserving a
            // foreign role.
            if (array_key_exists('vendor_id', $data)
                && (int) $data['vendor_id'] !== (int) $vendorAdmin->vendor_id
                && ! array_key_exists('role_id', $data)) {
                $data['role_id'] = null;
            }

            if (array_key_exists('role_id', $data)) {
                $this->assertRoleOwnership($targetVendorId, $data['role_id']);
            }
            $this->privilegePolicy->assertRetainsOwner($vendorAdmin, $data);

            $updated = $this->vendorAdminRepository->updateOne($data, $id);

            if (! $updated) {
                throw new Exception(__('basemodule::app.update-failed'));
            }

            // TENANCY-002: re-read the post-update vendor_id (a reassignment
            // may have just changed it) so nested profile/address rows are
            // never stamped with the stale pre-update vendor.
            if ($profileData !== []) {
                $vendorAdmin->profile()->updateOrCreate(
                    ['admin_id' => $vendorAdmin->id],
                    $profileData
                );
            }

            if ($addressData !== []) {
                $vendorAdmin->address()->updateOrCreate(
                    ['admin_id' => $vendorAdmin->id],
                    array_merge(['vendor_id' => $targetVendorId], $addressData)
                );
            } elseif ($targetVendorId !== $originalVendorId) {
                $vendorAdmin->address()->update(['vendor_id' => $targetVendorId]);
            }

            $this->audit('updated', $vendorAdmin->fresh(), $before, $actor);

            return true;
        });
    }

    /**
     * Soft-remove a vendor admin (REQ-031-005).
     *
     * Admin/vendor-portal `destroy` now routes through
     * `VendorAdminRepository::deleteAccount()` (sets `deleted_by_user_at`),
     * the same constitution-preferred soft-removal pattern the self-service
     * Auth-module deletion path already uses — instead of the generic
     * hard-delete. The row is preserved so FK references and audit trails stay
     * valid.
     *
     * @throws Exception
     */
    public function deleteOne(int $id, ?VendorAdmin $actor = null): bool
    {
        return $this->removeAccount($id, $actor, false);
    }

    public function deleteOwnAccount(VendorAdmin $actor): bool
    {
        return $this->removeAccount((int) $actor->id, $actor, true);
    }

    public function transferOwnership(VendorAdmin $actor, int $targetId, int $tenantId): void
    {
        DB::transaction(function () use ($actor, $targetId, $tenantId): void {
            $vendorId = (int) $actor->vendor_id;
            $this->privilegePolicy->lockVendors($vendorId);
            $this->privilegePolicy->lockWorkspace($vendorId, $tenantId);
            $owner = $this->privilegePolicy->currentActor((int) $actor->id, $vendorId, 'vendor-staff.update', $tenantId);
            if (! $owner->is_owner || (int) $owner->id === $targetId) {
                throw new VendorAdminPrivilegeDeniedException(__('vendoradmin::app.vendor.vendor_staff.cannot-transfer-ownership'));
            }

            $target = $this->lockedStaff($targetId, $vendorId, $owner);
            if (! $target->is_active || $target->blocked
                || ! $this->privilegePolicy->ownerRoleIsUsable($vendorId, (int) $target->role_id)) {
                throw new VendorAdminPrivilegeDeniedException(__('vendoradmin::app.vendor.vendor_staff.invalid-ownership-recipient'));
            }

            $before = $this->accessState($target);
            $target->update(['is_owner' => 1]);
            $owner->update(['is_owner' => 0]);
            $this->audit('ownership-transferred', $target, $before, $owner, ['previous_owner_id' => (int) $owner->id]);
        });
    }

    private function removeAccount(int $id, ?VendorAdmin $actor, bool $self): bool
    {
        $vendorId = (int) ($actor?->vendor_id ?? $this->vendorAdminRepository->findOrFail($id)->vendor_id);

        return DB::transaction(function () use ($id, $actor, $self, $vendorId) {
            $this->privilegePolicy->lockVendors($vendorId);
            $vendorAdmin = $this->lockedStaff($id, $vendorId, $actor);
            $before = $this->accessState($vendorAdmin);

            if ($actor !== null && ! $self) {
                $actor = $this->privilegePolicy->currentActor((int) $actor->id, $vendorId, 'vendor-staff.destroy');
                $this->privilegePolicy->assertCanDeleteStaff($actor, $vendorAdmin);
            }
            $this->privilegePolicy->assertRetainsOwner($vendorAdmin, ['deleted_by_user_at' => now()]);

            $deleted = $vendorAdmin->update(['deleted_by_user_at' => now()]);

            if (! $deleted) {
                throw new Exception(__('basemodule::app.not-found'));
            }

            $this->audit('removed', $vendorAdmin, $before, $actor);

            return true;
        });
    }

    public function toggleIsActive(int $id, ?VendorAdmin $actor = null): bool
    {
        $vendorId = (int) ($actor?->vendor_id ?? $this->vendorAdminRepository->findOrFail($id)->vendor_id);

        return DB::transaction(function () use ($id, $actor, $vendorId): bool {
            $this->privilegePolicy->lockVendors($vendorId);
            $target = $this->lockedStaff($id, $vendorId, $actor);

            return $this->updateOne(['is_active' => ! $target->is_active], $id, $actor);
        });
    }

    public function deactivateAdmin(int $id): bool
    {
        return $this->updateOne(['is_active' => false], $id);
    }

    /**
     * Restore a soft-removed vendor admin account (REQ-031-006).
     *
     * Routes through `VendorAdminRepository::restoreAccount()`, which clears the
     * `deleted_by_user_at` soft-removal marker (the previously-dead-code method
     * that does exactly this) — in addition to reactivating `is_active`. Before
     * this fix the restore endpoint only set `is_active = 1` and left
     * `deleted_by_user_at` set, so a "restored" account was never genuinely
     * restored.
     */
    public function restoreVendorAdminAccount(int $id): mixed
    {
        $vendorId = (int) VendorAdmin::withRemoved()->findOrFail($id)->vendor_id;

        return DB::transaction(function () use ($id, $vendorId): bool {
            $this->privilegePolicy->lockVendors($vendorId);
            $vendorAdmin = VendorAdmin::withRemoved()->where('vendor_id', $vendorId)->lockForUpdate()->findOrFail($id);
            $before = $this->accessState($vendorAdmin);
            $this->assertRoleOwnership($vendorId, $vendorAdmin->role_id);
            $restored = $vendorAdmin->update(['deleted_by_user_at' => null, 'is_active' => 1]);
            $this->audit('restored', $vendorAdmin, $before, null);

            return $restored;
        });
    }

    private function lockedStaff(int $id, int $vendorId, ?VendorAdmin $actor): VendorAdmin
    {
        $vendorAdmin = VendorAdmin::query()
            ->where('vendor_id', $vendorId)
            ->when($actor !== null, fn ($query) => $query->where('vendor_id', $actor->vendor_id))
            ->lockForUpdate()
            ->find($id);

        return $vendorAdmin ?? throw new Exception(__('basemodule::app.not-found'), 404);
    }

    private function assertRoleOwnership(int $vendorId, mixed $roleId): void
    {
        if ($roleId !== null && ! VendorRole::query()->where('vendor_id', $vendorId)->whereKey($roleId)->exists()) {
            throw new VendorAdminPrivilegeDeniedException(__('vendoradmin::app.vendor.vendor_staff.cannot-assign-privileged-role'));
        }
    }

    private function accessState(VendorAdmin $admin): array
    {
        return $admin->only(['vendor_id', 'role_id', 'is_owner', 'is_active', 'blocked', 'deleted_by_user_at']);
    }

    private function audit(string $event, VendorAdmin $subject, array $before, ?VendorAdmin $actor, array $details = []): void
    {
        $causer = $actor ?? Auth::guard('admin-api')->user();
        $properties = ['before' => $before, 'after' => $this->accessState($subject), 'vendor_id' => $subject->vendor_id] + $details;
        DB::afterCommit(fn () => activity('vendor-staff')->performedOn($subject)->causedBy($causer)
            ->event($event)->withProperties($properties)->log('vendor-staff.'.$event));
    }

    /**
     * PERF-001: queue the export workbook generation on the `exports` queue
     * instead of building/streaming the XLSX inline on the HTTP worker.
     */
    public function export(array $filters = [], int $chunkSize = 1000): array
    {
        return app(VendorStaffExportService::class)->start(Auth::getDefaultDriver(), $filters, $chunkSize);
    }

    /**
     * @param  ?int  $vendorId  TENANCY-001: non-null for vendor-portal imports
     *                          (the authenticated vendor, forced onto every
     *                          row); null for the Platform Admin surface,
     *                          which trusts each row's own vendor_id column.
     */
    public function import(UploadedFile $file, int $chunkSize = 500, ?int $vendorId = null, bool $override = true, ?int $actorId = null, ?int $tenantId = null): array
    {
        try {
            $uploadResult = $this->validateAndUploadImportFile($file);
            if (! $uploadResult['success']) {
                return $uploadResult;
            }

            $filePath = $uploadResult['file_path'];
            $jobId = Str::uuid()->toString();

            if ($vendorId === null) {
                ImportVendorAdminsJob::dispatch($filePath, $chunkSize, $jobId, $override)->onQueue('imports');
            } else {
                ImportVendorScopedAdminsJob::dispatch($filePath, $chunkSize, $jobId, $vendorId, $override, $actorId, $tenantId)->onQueue('imports');
            }

            return [
                'success' => true,
                'message' => __('vendoradmin::app.import.job_dispatched'),
                'data' => [
                    'job_id' => $jobId,
                    'file_name' => $file->getClientOriginalName(),
                    'file_size' => $this->formatBytes($file->getSize()),
                ],
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => __('vendoradmin::app.import.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    public function validateImport(UploadedFile $file, int $chunkSize = 500, ?int $vendorId = null, bool $override = true, ?int $actorId = null, ?int $tenantId = null): array
    {
        try {
            $uploadResult = $this->validateAndUploadImportFile($file);
            if (! $uploadResult['success']) {
                return $uploadResult;
            }

            $filePath = $uploadResult['file_path'];

            try {
                $import = new VendorAdminsImportPreview($chunkSize, $override, $vendorId, $actorId, $tenantId);
                Excel::import($import, $filePath, 'local');

                return [
                    'success' => true,
                    'message' => __('vendoradmin::app.import.preview_completed'),
                    'data' => ImportPreviewResponse::fromImportStats($import->getStats()),
                ];
            } finally {
                Storage::disk('local')->delete($filePath);
            }
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => __('vendoradmin::app.import.failed_to_start'),
                'errors' => [$e->getMessage()],
            ];
        }
    }

    // ── HandlesExcelImport configuration ──

    protected function importLangNamespace(): string
    {
        return 'vendoradmin::app.import';
    }

    protected function importStorageDirectory(): string
    {
        return 'vendor_admin_imports';
    }
}
