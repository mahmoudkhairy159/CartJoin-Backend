<?php

declare(strict_types=1);

namespace Modules\Admin\App\Services;

use Modules\Admin\App\Contracts\PermissionServiceInterface;
use Modules\Admin\App\Repositories\PermissionRepository;

class PermissionService implements PermissionServiceInterface
{
    public function __construct(
        private readonly PermissionRepository $permissionRepository
    ) {
    }

    /**
     * Get all permissions from ACL
     *
     * @return array
     */
    public function getAllPermissions(): array
    {
        return $this->permissionRepository->getAllPermissions();
    }
}
