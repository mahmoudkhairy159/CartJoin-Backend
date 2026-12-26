<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Repositories;

use Modules\VendorAdmin\App\Contracts\VendorPermissionRepositoryInterface;

/**
 * Plain (non-Eloquent) repository that surfaces the aggregated vendor-portal
 * ACL tree. Mirrors TenantAdmin's TenantPermissionRepository.
 */
class VendorPermissionRepository implements VendorPermissionRepositoryInterface
{
    public function getAllPermissions(): array
    {
        return core()->getVendorACL();
    }
}
