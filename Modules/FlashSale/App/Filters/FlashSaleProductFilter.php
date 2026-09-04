<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Filters;

use EloquentFilter\ModelFilter;

class FlashSaleProductFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereHas('flashSale', function ($q) use ($search) {
                $q->whereTranslationLike('name', "%$search%")
                    ->orWhereTranslationLike('slug', "%$search%");
            })
                ->orWhereHas('variant', function ($q) use ($search) {
                    $q->whereLike('sku', "%$search%")
                        ->orWhereTranslationLike('name', "%$search%");
                })
                ->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('code', "%$search%");
                });
        });
    }

    public function flashSaleId($id)
    {
        return $this->where('flash_sale_id', $id);
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function variantId($id)
    {
        return $this->where('variant_id', $id);
    }

    public function isActive($value)
    {
        return $this->where('is_active', (bool) $value);
    }
}
