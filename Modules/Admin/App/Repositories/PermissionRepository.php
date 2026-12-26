<?php

declare(strict_types=1);

namespace Modules\Admin\App\Repositories;

use Modules\Admin\App\Contracts\PermissionRepositoryInterface;

class PermissionRepository implements PermissionRepositoryInterface
{
    /**
     * Get all permissions from ACL
     */
    public function getAllPermissions(): array
    {
        return core()->getACL();
    }

    /**
     * Get all valid permission keys from the ACL catalog
     */
    public function getValidPermissionKeys(): array
    {
        $acl = core()->getACL();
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
