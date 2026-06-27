<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Repositories;

/**
 * Plain (non-Eloquent) repository that surfaces the aggregated vendor-portal
 * ACL tree. Mirrors TenantAdmin's TenantPermissionRepository.
 */
class VendorPermissionRepository
{
    public function getAllPermissions(): array
    {
        return core()->getVendorACL();
    }
}
