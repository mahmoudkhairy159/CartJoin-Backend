<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Filters;

use App\Support\ListDateRange;
use EloquentFilter\ModelFilter;

class ProductPriceFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereHas('variant', function ($q) use ($search) {
                $q->whereLike('sku', "%$search%")
                    ->orWhereTranslationLike('name', "%$search%")
                    ->orWhereHas('product', function ($q) use ($search) {
                        $q->whereLike('sku', "%$search%")
                            ->orWhereTranslationLike('name', "%$search%");
                    });
            })
                ->orWhereHas('vendor', function ($q) use ($search) {
                    $q->whereLike('email', "%$search%")
                        ->orWhereLike('phone', "%$search%")
                        ->orWhereTranslationLike('name', "%$search%");
                })
                ->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('code', "%$search%");
                });
        });
    }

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
            ListDateRange::apply($this, $dates);
        }

        return $this;
    }

    /**
     * Filter by whether a row is currently inside its validity window.
     *
     * "Active" is a time window, not a column: product_prices has no is_active
     * flag. A NULL start_at means "open-ended in the past" and a NULL end_at
     * means "open-ended in the future", so a row with both NULL is always
     * active.
     *
     * The method is named `active` to match the `active` request key both
     * controllers pass — eloquentfilter maps a request key to the identically
     * named method, so the old `activeOnly()` name meant this filter silently
     * never ran (036-pricing-audit REQ-036-003).
     *
     * active=0 returns the complement (rows not yet started or already ended)
     * rather than skipping the filter, which is what the old body did.
     */
    public function active($active = true): static
    {
        $now = now();

        if (! filter_var($active, FILTER_VALIDATE_BOOLEAN)) {
            return $this->where(function ($q) use ($now) {
                $q->where('start_at', '>', $now)
                    ->orWhere('end_at', '<', $now);
            });
        }

        return $this
            ->where(function ($q) use ($now) {
                $q->whereNull('start_at')->orWhere('start_at', '<=', $now);
            })
            ->where(function ($q) use ($now) {
                $q->whereNull('end_at')->orWhere('end_at', '>=', $now);
            });
    }
}
