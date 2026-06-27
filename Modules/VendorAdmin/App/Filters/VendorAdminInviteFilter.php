<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Filters;

use EloquentFilter\ModelFilter;

class VendorAdminInviteFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->whereLike('email', "%$search%");
    }

    public function vendorId($id)
    {
        return $this->where('vendor_id', $id);
    }

    public function roleId($id)
    {
        return $this->where('role_id', $id);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
