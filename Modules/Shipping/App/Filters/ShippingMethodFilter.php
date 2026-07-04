<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Filters;

use EloquentFilter\ModelFilter;

class ShippingMethodFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->whereTranslationLike('name', "%$search%");
    }

    public function type($type)
    {
        return $this->where('type', $type);
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function shippingZoneId($id)
    {
        return $this->where('shipping_zone_id', $id);
    }

    public function isActive($value)
    {
        return $this->where('is_active', (bool) $value);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
