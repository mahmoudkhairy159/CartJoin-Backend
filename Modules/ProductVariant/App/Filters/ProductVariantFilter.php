<?php

declare(strict_types=1);

namespace Modules\ProductVariant\App\Filters;

use EloquentFilter\ModelFilter;

class ProductVariantFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('sku', "%$search%")
                ->orWhereLike('name', "%$search%");
        });
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function productId($id)
    {
        return $this->where('product_id', $id);
    }

    public function isActive($value)
    {
        return $this->where('is_active', (bool) $value);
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
