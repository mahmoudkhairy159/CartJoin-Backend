<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Filters;

use EloquentFilter\ModelFilter;

class ShippingRateFilter extends ModelFilter
{
    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function shippingMethodId($id)
    {
        return $this->where('shipping_method_id', $id);
    }

    public function isFree($value)
    {
        return $this->where('is_free', (bool) $value);
    }

    public function amountRange($range): static
    {
        if (is_array($range) && count($range) === 2) {
            return $this->whereBetween('rate', $range);
        }

        return $this;
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
