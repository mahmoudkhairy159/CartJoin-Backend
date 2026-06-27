<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Contracts;

interface TenantPermissionServiceInterface
{
    public function getAllPermissions(): array;
}
