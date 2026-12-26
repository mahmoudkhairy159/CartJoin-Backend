<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Services;

use Modules\VendorAdmin\App\Contracts\VendorPermissionRepositoryInterface;
use Modules\VendorAdmin\App\Contracts\VendorPermissionServiceInterface;

class VendorPermissionService implements VendorPermissionServiceInterface
{
    public function __construct(
        private readonly VendorPermissionRepositoryInterface $permissionRepository
    ) {}

    public function getAllPermissions(): array
    {
        return $this->permissionRepository->getAllPermissions();
    }
}
