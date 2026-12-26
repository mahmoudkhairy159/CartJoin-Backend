<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Filters;

use App\Support\ListDateRange;
use EloquentFilter\ModelFilter;

class ShippingMethodFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereTranslationLike('name', "%$search%")
                ->orWhereTranslationLike('description', "%$search%")
                ->orWhereLike('carrier', "%$search%")
                ->orWhereHas('shippingZone', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%");
                })
                ->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('code', "%$search%");
                });
        });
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
            ListDateRange::apply($this, $dates);
        }

        return $this;
    }
}
