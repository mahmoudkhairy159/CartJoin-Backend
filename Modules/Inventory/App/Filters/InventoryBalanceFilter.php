<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Filters;

use EloquentFilter\ModelFilter;

class InventoryBalanceFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereHas('location', function ($q) use ($search) {
                $q->whereLike('code', "%$search%")
                    ->orWhereTranslationLike('name', "%$search%");
            })
                ->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('code', "%$search%");
                });
        });
    }

    public function tenantId($id): static
    {
        return $this->where('tenant_id', $id);
    }

    public function variantId($id): static
    {
        return $this->where('variant_id', $id);
    }

    public function locationId($id): static
    {
        return $this->where('location_id', $id);
    }

    public function lowStock($value = true): static
    {
        return $this->when($value, function ($q) {
            // available is derived (on_hand - reserved); never stored.
            $q->whereRaw('(on_hand - reserved) <= low_stock_threshold')
                ->whereNotNull('low_stock_threshold');
        });
    }

    public function vendorId($vendorId): static
    {
        return $this->whereIn('variant_id', function ($query) use ($vendorId) {
            $query->select('product_variants.id')
                ->from('product_variants')
                ->join('products', 'products.id', '=', 'product_variants.product_id')
                ->where('products.vendor_id', $vendorId);
        });
    }

    /** Balances of every variant of one product (admin product detail → Inventory tab). */
    public function productId($productId): static
    {
        return $this->whereIn('variant_id', function ($query) use ($productId) {
            $query->select('product_variants.id')
                ->from('product_variants')
                ->where('product_variants.product_id', (int) $productId);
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
