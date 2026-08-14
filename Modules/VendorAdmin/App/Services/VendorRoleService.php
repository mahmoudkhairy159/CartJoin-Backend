<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Services;

use Exception;
use Illuminate\Database\Eloquent\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\VendorAdmin\App\Contracts\VendorRoleServiceInterface;
use Modules\VendorAdmin\App\Enums\VendorRolePermissionType;
use Modules\VendorAdmin\App\Exceptions\VendorAdminPrivilegeDeniedException;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorRole;
use Modules\VendorAdmin\App\Repositories\VendorRoleRepository;

class VendorRoleService extends BaseService implements VendorRoleServiceInterface
{
    public function __construct(
        private readonly VendorRoleRepository $vendorRoleRepository,
        private readonly VendorAdminPrivilegePolicy $privilegePolicy
    ) {
        $this->model = new VendorRole;
    }

    protected function getRepository(): CustomBaseRepository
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
        // GAP-002/SEC-001: vendor-portal roles are always forced onto the
        // acting vendor and subject to the same grant-ceiling policy as
        // assigning an existing role to staff.
        if ($actor !== null) {
            $data['vendor_id'] = $actor->vendor_id;
            $this->privilegePolicy->assertCanGrantRolePayload(
                $actor,
                $this->permissionTypeFromLabel($data['permission_type'] ?? 'custom'),
                $data['permissions'] ?? null
            );
        }

        $data = $this->normalizePermissions($data);

        $record = $this->vendorRoleRepository->createOne($data);

        if (! $record) {
            throw new Exception(__('basemodule::app.create-failed'));
        }

        return $record;
    }

    /**
     * @throws Exception
     */
    public function findOneById(int $id, array $with = [], array $selected = [], array $withCount = []): VendorRole
    {
        $role = $this->vendorRoleRepository->getOneById($id, $with, $selected, $withCount);

        if (! $role) {
            throw new Exception(__('basemodule::app.not-found'), 404);
        }

        return $role;
    }

    /**
     * @throws Exception
     */
    public function updateOne(array $data, int $id, ?VendorAdmin $actor = null): bool
    {
        $role = $this->findOneById($id);

        if ($actor !== null) {
            $this->requireVendorOwnership($role, $actor);
            $this->privilegePolicy->assertCanGrantRolePayload(
                $actor,
                $this->permissionTypeFromLabel($data['permission_type'] ?? 'custom'),
                $data['permissions'] ?? null
            );
        }

        $data = $this->normalizePermissions($data);

        $updated = $this->vendorRoleRepository->updateOne($data, $id);

        if (! $updated) {
            throw new Exception(__('basemodule::app.update-failed'));
        }

        return (bool) $updated;
    }

    /**
     * @throws Exception
     */
    public function deleteOne(int $id, ?VendorAdmin $actor = null): bool
    {
        $role = $this->findOneById($id, [], [], ['vendorAdmins']);

        if ($actor !== null) {
            $this->requireVendorOwnership($role, $actor);
        }

        // GAP-002: a role with staff assigned to it cannot be deleted —
        // deleting it would silently leave those accounts with a
        // non-existent role_id.
        if ($role->vendor_admins_count > 0) {
            throw new Exception(__('vendoradmin::app.vendor.vendor_roles.cannot-delete-assigned-role'));
        }

        $deleted = $this->vendorRoleRepository->deleteOne($id);

        if (! $deleted) {
            throw new Exception(__('basemodule::app.delete-failed'));
        }

        return (bool) $deleted;
    }

    /**
     * GAP-002: cross-vendor role IDs map to 404, never 403 (anti-enumeration),
     * mirroring VendorAdminController::requireVendorOwnership().
     *
     * @throws Exception
     */
    private function requireVendorOwnership(VendorRole $role, VendorAdmin $actor): void
    {
        if ((int) $role->vendor_id !== (int) $actor->vendor_id) {
            throw new Exception(__('basemodule::app.not-found'));
        }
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
