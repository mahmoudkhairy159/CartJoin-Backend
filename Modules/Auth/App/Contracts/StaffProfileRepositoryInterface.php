<?php

declare(strict_types=1);

namespace Modules\Auth\App\Contracts;

use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\VendorAdmin\App\Models\VendorAdmin;

interface StaffProfileRepositoryInterface
{
    public function tenantProfile(TenantAdmin $actor, bool $includeSchedule = false): TenantAdmin;

    public function vendorProfile(VendorAdmin $actor, bool $includeVendor = true): VendorAdmin;
}
