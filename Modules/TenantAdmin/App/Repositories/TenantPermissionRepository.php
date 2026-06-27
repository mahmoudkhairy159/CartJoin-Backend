<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Repositories;

class TenantPermissionRepository
{
    public function getAllPermissions(): array
    {
        return core()->getTenantACL();
    }
}
