<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Filters;

use App\Support\ListDateRange;
use EloquentFilter\ModelFilter;

class VendorRoleFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->whereHas('translations', function ($q) use ($search) {
            $q->where('name', 'LIKE', "%$search%")
                ->orWhere('description', 'LIKE', "%$search%");
        });
    }

    /**
     * Scope the catalog to a single vendor. Consumed by the vendor-portal role
     * controller to enforce `vendor_roles` isolation (REQ-031-003): the portal
     * only ever lists/selects the acting vendor's own role definitions.
     */
    public function vendorId($vendorId): static
    {
        return $this->where('vendor_id', $vendorId);
    }

    public function permissionType($type)
    {
        return $this->where('permission_type', $type);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            ListDateRange::apply($this, $dates);
        }

        return $this;
    }
}
