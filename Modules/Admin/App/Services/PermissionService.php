<?php

declare(strict_types=1);

namespace Modules\Admin\App\Services;

use Modules\Admin\App\Contracts\PermissionRepositoryInterface;
use Modules\Admin\App\Contracts\PermissionServiceInterface;

class PermissionService implements PermissionServiceInterface
{
    public function __construct(
        private readonly PermissionRepositoryInterface $permissionRepository
    ) {}

    /**
     * Get all permissions from ACL
     */
    public function getAllPermissions(): array
    {
        return $this->permissionRepository->getAllPermissions();
    }
}
