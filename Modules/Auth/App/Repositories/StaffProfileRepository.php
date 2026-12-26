<?php

declare(strict_types=1);

namespace Modules\Auth\App\Repositories;

use Modules\Auth\App\Contracts\StaffProfileRepositoryInterface;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\VendorAdmin\App\Models\VendorAdmin;

final class StaffProfileRepository implements StaffProfileRepositoryInterface
{
    public function tenantProfile(TenantAdmin $actor, bool $includeSchedule = false): TenantAdmin
    {
        $relations = [
            'role' => fn ($query) => $query->where('tenant_roles.tenant_id', $actor->tenant_id),
        ];
        if ($includeSchedule) {
            $relations = [...$relations, 'tenant', 'workingDays', 'dayOff'];
        }

        return $actor->load($relations);
    }

    public function vendorProfile(VendorAdmin $actor, bool $includeVendor = true): VendorAdmin
    {
        // Staff can read their own permissions before selecting a store.
        $relations = [
            'role' => fn ($query) => $query->where('vendor_roles.vendor_id', $actor->vendor_id),
        ];
        if ($includeVendor) {
            $relations[] = 'vendor';
        }

        return $actor->load($relations);
    }
}
