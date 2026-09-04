<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Filters;

use EloquentFilter\ModelFilter;

class PriceListItemFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereHas('priceList', function ($q) use ($search) {
                $q->whereLike('name', "%$search%");
            });
        });
    }

    public function priceListId($id)
    {
        return $this->where('price_list_id', $id);
    }

    public function variantId($id)
    {
        return $this->where('variant_id', $id);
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
