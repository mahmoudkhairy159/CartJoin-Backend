<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Filters;

use EloquentFilter\ModelFilter;

class VendorRoleFilter extends ModelFilter
{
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
