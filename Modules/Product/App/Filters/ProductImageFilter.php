<?php

declare(strict_types=1);

namespace Modules\Product\App\Filters;

use EloquentFilter\ModelFilter;

class ProductImageFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('alt_text', "%$search%")
                ->orWhereHas('product', function ($q) use ($search) {
                    $q->whereLike('sku', "%$search%")
                        ->orWhereLike('slug', "%$search%")
                        ->orWhereTranslationLike('name', "%$search%");
                })
                ->orWhereHas('variant', function ($q) use ($search) {
                    $q->whereLike('sku', "%$search%")
                        ->orWhereTranslationLike('name', "%$search%");
                });
        });
    }

    public function productId($id)
    {
        return $this->where('product_id', $id);
    }

    public function variantId($id)
    {
        return $this->where('variant_id', $id);
    }

    public function isPrimary($value)
    {
        return $this->where('is_primary', (bool) $value);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
