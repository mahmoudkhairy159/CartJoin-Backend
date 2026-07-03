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

    public function vendorId($id)
    {
        return $this->where('vendor_id', $id);
    }

    public function variantId($id)
    {
        return $this->where('variant_id', $id);
    }

    /**
     * `type` is stored as a tinyInteger backed by ProductPriceType.
     * Accepts either the int value or the enum name.
     */
    public function type($type)
    {
        return $this->where('type', $type);
    }

    public function minQty($qty)
    {
        return $this->where('min_quantity', '<=', $qty);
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

    /**
     * Restrict to rows currently inside their validity window.
     */
    public function activeOnly($active = true): static
    {
        if (! $active) {
            return $this;
        }

        $now = now();

        return $this
            ->where(function ($q) use ($now) {
                $q->whereNull('start_at')->orWhere('start_at', '<=', $now);
            })
            ->where(function ($q) use ($now) {
                $q->whereNull('end_at')->orWhere('end_at', '>=', $now);
            });
    }
}
