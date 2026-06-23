<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Filters;

use EloquentFilter\ModelFilter;

class ProductPriceFilter extends ModelFilter
{
    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function variantId($id)
    {
        return $this->where('variant_id', $id);
    }

    public function type($type)
    {
        return $this->where('type', $type);
    }

    public function priceRange($range): static
    {
        if (is_array($range) && count($range) === 2) {
            return $this->whereBetween('price', $range);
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
