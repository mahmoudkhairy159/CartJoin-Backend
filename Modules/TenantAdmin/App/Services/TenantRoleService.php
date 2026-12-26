<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Services;

use Exception;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\BaseModule\App\Services\BaseService;
use Modules\TenantAdmin\App\Contracts\TenantRoleRepositoryInterface;
use Modules\TenantAdmin\App\Contracts\TenantRoleServiceInterface;
use Modules\TenantAdmin\App\Enums\TenantRolePermissionType;
use Modules\TenantAdmin\App\Exceptions\TenantRoleInUseException;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;

class TenantRoleService extends BaseService implements TenantRoleServiceInterface
{
    public function __construct(
        private readonly TenantRoleRepositoryInterface $tenantRoleRepository,
        private readonly TenantRolePrivilegePolicy $privilegePolicy,
        private readonly TenantStaffPolicy $staffPolicy,
        private readonly AuditLogServiceInterface $audit,
    ) {}

    protected function getRepository(): TenantRoleRepositoryInterface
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
        $tenantId = (int) ($actingAdmin?->tenant_id ?? $data['tenant_id']);

        return DB::transaction(function () use ($data, $actingAdmin, $tenantId): TenantRole {
            $this->staffPolicy->lockTenants($tenantId);
            if ($actingAdmin !== null) {
                $actingAdmin = $this->staffPolicy->actor($tenantId, (int) $actingAdmin->id, 'tenant-roles.create');
            }
            $this->privilegePolicy->assertCanGrantRolePayload(
                $actingAdmin,
                (string) ($data['permission_type'] ?? 'custom'),
                $data['permissions'] ?? null,
            );

            $this->assertNameAvailable($data, $tenantId);
            $data['tenant_id'] = $tenantId;
            $record = $this->tenantRoleRepository->createOne($this->normalizePermissions($data));
            if (! $record) {
                throw new Exception(__('basemodule::app.create-failed'));
            }
            $this->audit->recordTransactional($tenantId, 'tenant_role_created', $record, [], $actingAdmin ?? Auth::guard('admin-api')->user());

            return $record;
        });
    }

    public function detailForTenant(int $tenantId, int $roleId): TenantRole
    {
        return $this->tenantRoleRepository->detailForTenant($tenantId, $roleId);
    }

    /** @throws ModelNotFoundException */
    public function findOneById(int $id, array $with = [], array $selected = [], array $withCount = []): TenantRole
    {
        $role = $this->tenantRoleRepository->getOneById($id, $with, $selected, $withCount);

        if (! $role) {
            throw (new ModelNotFoundException)->setModel(TenantRole::class, [$id]);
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
        $tenantId ??= (int) $this->findOneById($id)->tenant_id;

        return DB::transaction(function () use ($data, $id, $actingAdmin, $tenantId): bool {
            $this->staffPolicy->lockTenants($tenantId);
            $role = $this->tenantRoleRepository->lockForTenant($tenantId, $id);

            if ($actingAdmin !== null) {
                $actingAdmin = $this->staffPolicy->actor($tenantId, (int) $actingAdmin->id, 'tenant-roles.update');
                $this->privilegePolicy->assertCanGrantRolePayload($actingAdmin, $role->permission_type->label(), $role->permissions);
            }
            $permissionType = (string) ($data['permission_type'] ?? 'custom');
            $this->privilegePolicy->assertCanGrantRolePayload($actingAdmin, $permissionType, $data['permissions'] ?? null);
            if ($permissionType !== TenantRolePermissionType::ALL->label()
                && $this->tenantRoleRepository->assignedToOwner($role)) {
                throw new TenantRoleInUseException(__('tenantadmin::app.staff.owner-role-protected'));
            }

            $this->assertNameAvailable($data, $tenantId, $id);
            $updated = $this->tenantRoleRepository->updateOne($this->normalizePermissions($data), $id);
            if (! $updated) {
                throw new Exception(__('basemodule::app.update-failed'));
            }
            $this->audit->recordTransactional($tenantId, 'tenant_role_updated', $role, [], $actingAdmin ?? Auth::guard('admin-api')->user());

            return true;
        });
    }

    /**
     * GAP-001: an optional $tenantId enforces tenant ownership (defense in
     * depth). A role still assigned to tenant admins cannot be deleted —
     * mirrors the Admin module's `RoleInUseException` guard, applied here to
     * both the Admin and Tenant surfaces since they share this Service.
     *
     * @throws Exception
     */
    public function deleteOne(int $id, ?int $tenantId = null, ?TenantAdmin $actingAdmin = null): bool
    {
        $this->requireTenantOwnership($id, $tenantId);
        $tenantId ??= (int) $this->findOneById($id)->tenant_id;

        return DB::transaction(function () use ($id, $actingAdmin, $tenantId): bool {
            $this->staffPolicy->lockTenants($tenantId);
            $role = $this->tenantRoleRepository->lockForTenant($tenantId, $id);
            if ($actingAdmin !== null) {
                $actingAdmin = $this->staffPolicy->actor($tenantId, (int) $actingAdmin->id, 'tenant-roles.destroy');
                $this->privilegePolicy->assertCanGrantRolePayload($actingAdmin, $role->permission_type->label(), $role->permissions);
            }
            $assignedCount = $this->tenantRoleRepository->assignmentCount($role);
            if ($assignedCount > 0) {
                throw new TenantRoleInUseException(__('tenantadmin::app.tenant.tenant-roles.cannot-delete-in-use', ['count' => $assignedCount]));
            }
            $deleted = $this->tenantRoleRepository->deleteOne($id);
            if (! $deleted) {
                throw new Exception(__('basemodule::app.delete-failed'));
            }
            $this->audit->recordTransactional($tenantId, 'tenant_role_deleted', $role, [], $actingAdmin ?? Auth::guard('admin-api')->user());

            return true;
        });
    }

    private function assertNameAvailable(array $data, int $tenantId, ?int $exceptId = null): void
    {
        foreach (core()->getSupportedLanguagesKeys() as $locale) {
            $name = $data[$locale]['name'] ?? null;
            if (is_string($name) && $this->tenantRoleRepository->usesName($tenantId, $locale, $name, $exceptId)) {
                throw ValidationException::withMessages([$locale.'.name' => __('validation.unique', ['attribute' => $locale.'.name'])]);
            }
        }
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
            throw (new ModelNotFoundException)->setModel(TenantRole::class, [$id]);
        }
    }
}
