<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Services;

use Exception;
use Illuminate\Database\Eloquent\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\TenantAdmin\App\Contracts\TenantRoleServiceInterface;
use Modules\TenantAdmin\App\Exceptions\TenantRoleInUseException;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\TenantAdmin\App\Repositories\TenantRoleRepository;

class TenantRoleService extends BaseService implements TenantRoleServiceInterface
{
    public function __construct(
        private readonly TenantRoleRepository $tenantRoleRepository,
        private readonly TenantRolePrivilegePolicy $privilegePolicy,
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->tenantRoleRepository;
    }

    public function getAllWithoutPagination(
        array $filters = [],
        array $with = [],
        array $selected = [],
        ?string $sortBy = null,
        string $sortDirection = 'desc',
        array $withCount = []
    ): Collection {
        return $this->tenantRoleRepository
            ->getAll($filters, $with, $selected, $sortBy, $sortDirection, $withCount)
            ->get();
    }

    /**
     * GAP-001: an optional acting tenant admin enforces the grant-ceiling
     * policy — Platform Admin (null actor) remains exempt by design.
     *
     * @throws Exception
     */
    public function createOne(array $data, ?TenantAdmin $actingAdmin = null): TenantRole
    {
        // Null actingAdmin (Platform Admin) is exempt inside the policy.
        $this->privilegePolicy->assertCanGrantRolePayload(
            $actingAdmin,
            (string) ($data['permission_type'] ?? 'custom'),
            $data['permissions'] ?? null,
        );

        $data = $this->normalizePermissions($data);

        $record = $this->tenantRoleRepository->createOne($data);

        if (! $record) {
            throw new Exception(__('basemodule::app.create-failed'));
        }

        return $record;
    }

    /** @throws Exception */
    public function findOneById(int $id, array $with = [], array $selected = [], array $withCount = []): TenantRole
    {
        $role = $this->tenantRoleRepository->getOneById($id, $with, $selected, $withCount);

        if (! $role) {
            throw new Exception(__('basemodule::app.not-found'), 404);
        }

        return $role;
    }

    /**
     * GAP-001: an optional $tenantId enforces tenant ownership (defense in
     * depth) and an optional $actingAdmin enforces the grant-ceiling policy.
     * Both are null on the cross-tenant Platform Admin surface, by design.
     *
     * @throws Exception
     */
    public function updateOne(array $data, int $id, ?int $tenantId = null, ?TenantAdmin $actingAdmin = null): bool
    {
        $this->requireTenantOwnership($id, $tenantId);

        // Null actingAdmin (Platform Admin) is exempt inside the policy.
        $this->privilegePolicy->assertCanGrantRolePayload(
            $actingAdmin,
            (string) ($data['permission_type'] ?? 'custom'),
            $data['permissions'] ?? null,
        );

        $data = $this->normalizePermissions($data);

        $updated = $this->tenantRoleRepository->updateOne($data, $id);

        if (! $updated) {
            throw new Exception(__('basemodule::app.update-failed'));
        }

        return (bool) $updated;
    }

    /**
     * GAP-001: an optional $tenantId enforces tenant ownership (defense in
     * depth). A role still assigned to tenant admins cannot be deleted —
     * mirrors the Admin module's `RoleInUseException` guard, applied here to
     * both the Admin and Tenant surfaces since they share this Service.
     *
     * @throws Exception
     */
    public function deleteOne(int $id, ?int $tenantId = null): bool
    {
        $this->requireTenantOwnership($id, $tenantId);

        $role = $this->findOneById($id);

        $assignedCount = $role->tenantAdmins()->count();

        if ($assignedCount > 0) {
            throw new TenantRoleInUseException(__('tenantadmin::app.tenant.tenant-roles.cannot-delete-in-use', ['count' => $assignedCount]));
        }

        $deleted = $this->tenantRoleRepository->deleteOne($id);

        if (! $deleted) {
            throw new Exception(__('basemodule::app.delete-failed'));
        }

        return (bool) $deleted;
    }

    private function normalizePermissions(array $data): array
    {
        if (($data['permission_type'] ?? null) === 'all') {
            $data['permissions'] = null;
        }

        return $data;
    }

    /**
     * GAP-001 (mirroring REQ-028-007 on TenantAdminService): verify the role
     * belongs to the acting tenant. Throws a "not found" message (mapped to
     * 404 by the controller) when the id is absent or belongs to another
     * tenant — cross-tenant existence is never enumerable (Constitution
     * Principle I). A null $tenantId skips the check (Platform Admin is
     * cross-tenant by design).
     *
     * @throws Exception
     */
    private function requireTenantOwnership(int $id, ?int $tenantId): void
    {
        if ($tenantId === null) {
            return;
        }

        $role = $this->tenantRoleRepository->getOneById($id);

        if (! $role || (int) $role->tenant_id !== (int) $tenantId) {
            throw new Exception(__('basemodule::app.not-found'));
        }
    }
}
