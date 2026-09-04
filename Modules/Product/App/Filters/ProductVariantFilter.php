<?php

declare(strict_types=1);

namespace Modules\Product\App\Filters;

use EloquentFilter\ModelFilter;

class ProductVariantFilter extends ModelFilter
{
    public function productId($id): static
    {
        return $this->where('product_id', $id);
    }

    public function tenantId($id): static
    {
        return $this->where('tenant_id', $id);
    }

    public function vendorId($id): static
    {
        return $this->whereHas('product', function ($q) use ($id) {
            $q->where('vendor_id', $id);
        });
    }

    public function isActive($value = true): static
    {
        return $this->where('is_active', $value);
    }

    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('sku', "%$search%")
                ->orWhereTranslationLike('name', "%$search%")
                ->orWhereHas('product', function ($q) use ($search) {
                    $q->whereLike('sku', "%$search%")
                        ->orWhereLike('slug', "%$search%")
                        ->orWhereTranslationLike('name', "%$search%");
                })
                ->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('code', "%$search%");
                });
        });
    }
}
