<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Services;

use Modules\VendorAdmin\App\Contracts\VendorPermissionServiceInterface;
use Modules\VendorAdmin\App\Repositories\VendorPermissionRepository;

class VendorPermissionService implements VendorPermissionServiceInterface
{
    public function __construct(
        private readonly VendorPermissionRepository $permissionRepository
    ) {}

    public function getAllPermissions(): array
    {
        return $this->permissionRepository->getAllPermissions();
    }
}
