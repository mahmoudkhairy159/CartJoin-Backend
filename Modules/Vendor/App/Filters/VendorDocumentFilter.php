<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Filters;

use EloquentFilter\ModelFilter;

class VendorDocumentFilter extends ModelFilter
{
    public function vendorId($id)
    {
        return $this->where('vendor_id', $id);
    }

    public function type($type)
    {
        return $this->where('type', $type);
    }

    public function status($status)
    {
        return $this->where('status', $status);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
