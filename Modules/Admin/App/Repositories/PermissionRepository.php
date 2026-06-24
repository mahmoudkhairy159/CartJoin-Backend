<?php

declare(strict_types=1);

namespace Modules\Admin\App\Repositories;

class PermissionRepository
{
    /**
     * Get all permissions from ACL
     */
    public function getAllPermissions(): array
    {
        return core()->getACL();
    }
}
