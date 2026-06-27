<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Services;

use Modules\TenantAdmin\App\Contracts\TenantPermissionServiceInterface;
use Modules\TenantAdmin\App\Repositories\TenantPermissionRepository;

class TenantPermissionService implements TenantPermissionServiceInterface
{
    public function __construct(
        private readonly TenantPermissionRepository $permissionRepository
    ) {}

    public function getAllPermissions(): array
    {
        return $this->permissionRepository->getAllPermissions();
    }
}
