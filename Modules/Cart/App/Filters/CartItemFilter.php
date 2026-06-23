<?php

declare(strict_types=1);

namespace Modules\Cart\App\Filters;

use EloquentFilter\ModelFilter;

class CartItemFilter extends ModelFilter
{
    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function cartId($id)
    {
        return $this->where('cart_id', $id);
    }

    public function variantId($id)
    {
        return $this->where('variant_id', $id);
    }

    public function amountRange($range): static
    {
        if (is_array($range) && count($range) === 2) {
            return $this->whereBetween('line_total', $range);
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
