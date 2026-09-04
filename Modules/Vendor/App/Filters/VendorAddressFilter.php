<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Filters;

use EloquentFilter\ModelFilter;

class VendorAddressFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('line1', "%$search%")
                ->orWhereLike('line2', "%$search%")
                ->orWhereLike('postal_code', "%$search%")
                ->orWhereLike('phone', "%$search%")
                ->orWhereHas('vendor', function ($q) use ($search) {
                    $q->whereLike('email', "%$search%")
                        ->orWhereLike('phone', "%$search%")
                        ->orWhereLike('slug', "%$search%")
                        ->orWhereTranslationLike('name', "%$search%");
                })
                ->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('code', "%$search%");
                });
        });
    }

    public function vendorId($id)
    {
        return $this->where('vendor_id', $id);
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function type($type)
    {
        return $this->where('type', $type);
    }

    public function countryId($id)
    {
        return $this->where('country_id', $id);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
