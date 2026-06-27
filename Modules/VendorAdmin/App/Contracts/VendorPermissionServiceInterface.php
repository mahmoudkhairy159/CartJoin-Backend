<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Contracts;

interface VendorPermissionServiceInterface
{
    /**
     * Return the aggregated vendor-portal ACL tree (core().getVendorACL()).
     */
    public function getAllPermissions(): array;
}
