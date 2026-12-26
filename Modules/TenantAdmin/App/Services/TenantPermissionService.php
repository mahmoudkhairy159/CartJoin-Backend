<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Services;

use Modules\TenantAdmin\App\Contracts\TenantPermissionRepositoryInterface;
use Modules\TenantAdmin\App\Contracts\TenantPermissionServiceInterface;

class TenantPermissionService implements TenantPermissionServiceInterface
{
    public function __construct(
        private readonly TenantPermissionRepositoryInterface $permissionRepository
    ) {}

    public function getAllPermissions(): array
    {
        return $this->permissionRepository->getAllPermissions();
    }
}
