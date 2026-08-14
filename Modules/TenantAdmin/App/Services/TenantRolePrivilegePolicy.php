<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Services;

use Modules\TenantAdmin\App\Enums\TenantRolePermissionType;
use Modules\TenantAdmin\App\Exceptions\TenantRolePrivilegeDeniedException;
use Modules\TenantAdmin\App\Models\TenantAdmin;

/**
 * Service-level tenant-role grant-ceiling policy (GAP-001), mirroring the
 * Admin module's `AdminPrivilegePolicy`.
 *
 * documentation/business-requirements/tenant-admin.md: "Tenant Admin cannot
 * grant permissions they do not hold." Only invoked from the tenant-facing
 * surface — the Platform Admin surface is cross-tenant by design and passes
 * a null actor, which skips this policy entirely (see TenantRoleService).
 */
final class TenantRolePrivilegePolicy
{
    /**
     * @param  array<int, mixed>|null  $permissions
     */
    public function assertCanGrantRolePayload(?TenantAdmin $actor, string $permissionType, ?array $permissions): void
    {
        $this->requireActor($actor);

        if ($this->isFullyPrivileged($actor)) {
            return;
        }

        if ($permissionType === TenantRolePermissionType::ALL->label()) {
            throw new TenantRolePrivilegeDeniedException(__('tenantadmin::app.tenant.tenant-roles.cannot-grant-all-permission-type'));
        }

        $actorPermissions = $this->permissionKeys($actor);

        foreach (array_values(array_unique($permissions ?? [])) as $permission) {
            if (! is_string($permission) || ! in_array($permission, $actorPermissions, true)) {
                throw new TenantRolePrivilegeDeniedException(__('tenantadmin::app.tenant.tenant-roles.cannot-grant-permissions-beyond-grant'));
            }
        }
    }

    private function requireActor(?TenantAdmin $actor): void
    {
        if ($actor === null) {
            throw new TenantRolePrivilegeDeniedException(__('tenantadmin::app.tenant.tenant-roles.privilege-actor-required'));
        }
    }

    private function isFullyPrivileged(TenantAdmin $actor): bool
    {
        $actor->loadMissing('role');

        return $actor->role !== null && $actor->role->permission_type === TenantRolePermissionType::ALL;
    }

    /**
     * @return list<string>
     */
    private function permissionKeys(TenantAdmin $actor): array
    {
        $actor->loadMissing('role');

        if ($actor->role === null || $actor->role->permission_type === TenantRolePermissionType::ALL) {
            return [];
        }

        return array_values(array_unique(array_filter(
            $actor->role->permissions ?? [],
            static fn ($permission): bool => is_string($permission) && $permission !== ''
        )));
    }
}
