<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Filters;

use EloquentFilter\ModelFilter;

class VendorRoleFilter extends ModelFilter
{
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
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
