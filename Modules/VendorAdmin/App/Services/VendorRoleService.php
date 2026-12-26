<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Services;

use Exception;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\BaseModule\App\Services\BaseService;
use Modules\VendorAdmin\App\Contracts\VendorRoleRepositoryInterface;
use Modules\VendorAdmin\App\Contracts\VendorRoleServiceInterface;
use Modules\VendorAdmin\App\Enums\VendorRolePermissionType;
use Modules\VendorAdmin\App\Exceptions\VendorAdminPrivilegeDeniedException;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorRole;

class VendorRoleService extends BaseService implements VendorRoleServiceInterface
{
    public function __construct(
        private readonly VendorRoleRepositoryInterface $vendorRoleRepository,
        private readonly VendorAdminPrivilegePolicy $privilegePolicy
    ) {
        $this->model = new VendorRole;
    }

    protected function getRepository(): VendorRoleRepositoryInterface
    {
        return $this->vendorRoleRepository;
    }

    public function getAllWithoutPagination(
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        array $withCount = []
    ): Collection {
        return $this->vendorRoleRepository
            ->getAll($filters, $with, $selected, $sortBy, $sortDirection, $withCount)
            ->get();
    }

    /**
     * @throws Exception
     */
    public function createOne(array $data, ?VendorAdmin $actor = null): VendorRole
    {
        return DB::transaction(function () use ($data, $actor): VendorRole {
            $vendorId = (int) ($actor?->vendor_id ?? $data['vendor_id']);
            $this->privilegePolicy->lockVendors($vendorId);
            $data['vendor_id'] = $vendorId;
            if ($actor !== null) {
                $actor = $this->privilegePolicy->currentActor((int) $actor->id, $vendorId, 'vendor-roles.create');
                $this->privilegePolicy->assertCanGrantRolePayload(
                    $actor,
                    $this->permissionTypeFromLabel($data['permission_type'] ?? 'custom'),
                    $data['permissions'] ?? null,
                );
            }

            $record = $this->vendorRoleRepository->createOne($this->normalizePermissions($data));
            if (! $record) {
                throw new Exception(__('basemodule::app.create-failed'));
            }

            $this->audit('created', $record, [], $this->grants($record), 0, $actor);

            return $record;
        });
    }

    /**
     * @throws Exception
     */
    public function findOneById(int $id, array $with = [], array $selected = [], array $withCount = []): VendorRole
    {
        $role = $this->vendorRoleRepository->getOneById($id, $with, $selected, $withCount);

        if (! $role) {
            throw new ModelNotFoundException;
        }

        return $role;
    }

    /**
     * @throws Exception
     */
    public function updateOne(array $data, int $id, ?VendorAdmin $actor = null): bool
    {
        return DB::transaction(function () use ($data, $id, $actor): bool {
            $role = $this->lockedRole($id, $actor);
            $vendorId = (int) $role->vendor_id;
            $before = $this->grants($role);
            $type = isset($data['permission_type'])
                ? $this->permissionTypeFromLabel($data['permission_type'])
                : $role->permission_type;
            $permissions = $type === VendorRolePermissionType::ALL ? [] : ($data['permissions'] ?? $role->permissions ?? []);
            sort($permissions);
            $after = ['permission_type' => $type->value, 'permissions' => array_values(array_unique($permissions))];
            $grantChanged = $before !== $after;

            if ($actor !== null) {
                $actor = $this->privilegePolicy->currentActor((int) $actor->id, $vendorId, 'vendor-roles.update');
                $this->privilegePolicy->assertCanAssignRole($actor, $role);
                $this->privilegePolicy->assertCanGrantRolePayload($actor, $type, $permissions);
                if ($grantChanged && (int) $actor->role_id === $id) {
                    throw new VendorAdminPrivilegeDeniedException(__('vendoradmin::app.vendor.vendor_staff.cannot-change-own-security-fields'));
                }
                if ($grantChanged && ! $actor->is_owner && $this->vendorRoleRepository->assignedToOwner($role)) {
                    throw new VendorAdminPrivilegeDeniedException(__('vendoradmin::app.vendor.vendor_staff.cannot-mutate-owner'));
                }
            }

            if ($grantChanged && ! $this->privilegePolicy->grantsStaffManagement($type, $permissions)) {
                foreach ($role->vendorAdmins()->where('is_owner', 1)->where('is_active', 1)->where('blocked', 0)->get() as $owner) {
                    $this->privilegePolicy->assertRetainsOwner($owner, ['role_id' => null], $id);
                }
            }

            unset($data['vendor_id']);
            if (! $this->vendorRoleRepository->updateOne($this->normalizePermissions($data), $id)) {
                throw new Exception(__('basemodule::app.update-failed'));
            }

            $affected = $grantChanged ? $role->vendorAdmins()->increment('token_version') : 0;
            $this->audit('updated', $role, $before, $after, $affected, $actor);

            return true;
        });
    }

    /**
     * @throws Exception
     */
    public function deleteOne(int $id, ?VendorAdmin $actor = null): bool
    {
        return DB::transaction(function () use ($id, $actor): bool {
            $role = $this->lockedRole($id, $actor);
            if ($actor !== null) {
                $actor = $this->privilegePolicy->currentActor((int) $actor->id, (int) $role->vendor_id, 'vendor-roles.destroy');
                $this->privilegePolicy->assertCanAssignRole($actor, $role);
            }

            if ($this->vendorRoleRepository->assignedIncludingRemoved($role)) {
                throw ValidationException::withMessages([
                    'role' => __('vendoradmin::app.vendor.vendor_roles.cannot-delete-assigned-role'),
                ]);
            }

            if (! $this->vendorRoleRepository->deleteOne($id)) {
                throw new Exception(__('basemodule::app.delete-failed'));
            }

            $this->audit('deleted', $role, $this->grants($role), [], 0, $actor);

            return true;
        });
    }

    /**
     * GAP-002: cross-vendor role IDs map to 404, never 403 (anti-enumeration),
     * mirroring VendorAdminController::requireVendorOwnership().
     *
     * @throws Exception
     */
    private function lockedRole(int $id, ?VendorAdmin $actor): VendorRole
    {
        $vendorId = (int) ($actor?->vendor_id ?? $this->findOneById($id)->vendor_id);
        $this->privilegePolicy->lockVendors($vendorId);

        return $this->vendorRoleRepository->lockForVendor($vendorId, $id)
            ?? throw new ModelNotFoundException;
    }

    private function grants(VendorRole $role): array
    {
        $permissions = $role->permission_type === VendorRolePermissionType::ALL ? [] : ($role->permissions ?? []);
        sort($permissions);

        return ['permission_type' => $role->permission_type->value, 'permissions' => array_values(array_unique($permissions))];
    }

    private function audit(string $event, VendorRole $role, array $before, array $after, int $affected, ?VendorAdmin $actor): void
    {
        $causer = $actor ?? Auth::guard('admin-api')->user();
        $properties = ['vendor_id' => $role->vendor_id, 'before' => $before, 'after' => $after, 'affected_staff' => $affected];
        DB::afterCommit(fn () => activity('vendor-role')->performedOn($role)->causedBy($causer)
            ->event($event)->withProperties($properties)->log('vendor-role.'.$event));
    }

    private function permissionTypeFromLabel(string $label): VendorRolePermissionType
    {
        return $label === 'all' ? VendorRolePermissionType::ALL : VendorRolePermissionType::CUSTOM;
    }

    /**
     * When a role grants all permissions, the stored permissions list must be
     * cleared (the hasPermission() check short-circuits on permission_type=all).
     */
    private function normalizePermissions(array $data): array
    {
        if (($data['permission_type'] ?? null) === 'all') {
            $data['permissions'] = null;
        }

        return $data;
    }
}
