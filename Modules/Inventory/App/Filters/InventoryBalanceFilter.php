<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Filters;

use EloquentFilter\ModelFilter;

class InventoryBalanceFilter extends ModelFilter
{
    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function variantId($id)
    {
        return $this->where('variant_id', $id);
    }

    public function locationId($id)
    {
        return $this->where('location_id', $id);
    }

    public function lowStock($value = true): static
    {
        return $this->when($value, function ($q) {
            $q->whereColumn('available', '<=', 'low_stock_threshold')
                ->whereNotNull('low_stock_threshold');
        });
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
