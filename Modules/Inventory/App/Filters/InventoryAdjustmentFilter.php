<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Filters;

use EloquentFilter\ModelFilter;

class InventoryAdjustmentFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('reason', "%$search%")
                ->orWhereLike('notes', "%$search%")
                ->orWhereHas('location', function ($q) use ($search) {
                    $q->whereLike('code', "%$search%")
                        ->orWhereTranslationLike('name', "%$search%");
                })
                ->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('code', "%$search%");
                });
        });
    }

    public function status($status)
    {
        return $this->where('status', $status);
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function locationId($id)
    {
        return $this->where('location_id', $id);
    }

    /**
     * Adjustments touching at least one variant owned by this vendor's own
     * products. Mirrors InventoryBalanceFilter::vendorId — `inventory_adjustments`
     * carries no vendor_id, so ownership is resolved through the items.
     */
    public function vendorId($vendorId): static
    {
        return $this->whereHas('items', function ($q) use ($vendorId) {
            $q->whereIn('variant_id', function ($query) use ($vendorId) {
                $query->select('product_variants.id')
                    ->from('product_variants')
                    ->join('products', 'products.id', '=', 'product_variants.product_id')
                    ->where('products.vendor_id', $vendorId);
            });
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
