<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Contracts;

interface TenantPermissionRepositoryInterface
{
    public function getAllPermissions(): array;
}
