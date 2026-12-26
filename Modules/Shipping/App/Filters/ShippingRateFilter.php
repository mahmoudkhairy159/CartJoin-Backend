<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Filters;

use App\Support\ListDateRange;
use EloquentFilter\ModelFilter;

class ShippingRateFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereHas('shippingMethod', function ($q) use ($search) {
                $q->whereTranslationLike('name', "%$search%")
                    ->orWhereLike('carrier', "%$search%");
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
            ListDateRange::apply($this, $dates);
        }

        return $this;
    }
}
