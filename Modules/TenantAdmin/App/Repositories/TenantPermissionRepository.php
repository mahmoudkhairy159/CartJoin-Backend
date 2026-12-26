<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Repositories;

use Modules\TenantAdmin\App\Contracts\TenantPermissionRepositoryInterface;

class TenantPermissionRepository implements TenantPermissionRepositoryInterface
{
    public function getAllPermissions(): array
    {
        return core()->getTenantACL();
    }

    /**
     * Get all valid tenant permission keys from the tenant ACL catalog
     * (GAP-001: used to reject role payloads that grant keys outside the
     * documented tenant surface).
     */
    public function getValidPermissionKeys(): array
    {
        $acl = core()->getTenantACL();
        $keys = [];

        foreach ($acl as $group) {
            if (isset($group['permissions']) && is_array($group['permissions'])) {
                foreach ($group['permissions'] as $permission) {
                    if (isset($permission['key'])) {
                        $keys[] = $permission['key'];
                    }
                }
            }
        }

        return $keys;
    }
}
