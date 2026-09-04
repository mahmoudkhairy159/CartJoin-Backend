<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Filters;

use EloquentFilter\ModelFilter;

class ProductRelationFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereHas('tenant', function ($q) use ($search) {
                $q->whereTranslationLike('name', "%$search%")
                    ->orWhereLike('code', "%$search%");
            })
                ->orWhereIn('product_id', function ($q) use ($search) {
                    $q->select('products.id')
                        ->from('products')
                        ->leftJoin('product_translations', 'product_translations.product_id', '=', 'products.id')
                        ->where(function ($q) use ($search) {
                            $q->where('products.sku', 'like', "%$search%")
                                ->orWhere('products.slug', 'like', "%$search%")
                                ->orWhere('product_translations.name', 'like', "%$search%")
                                ->orWhere('product_translations.slug', 'like', "%$search%");
                        });
                })
                ->orWhereIn('related_product_id', function ($q) use ($search) {
                    $q->select('products.id')
                        ->from('products')
                        ->leftJoin('product_translations', 'product_translations.product_id', '=', 'products.id')
                        ->where(function ($q) use ($search) {
                            $q->where('products.sku', 'like', "%$search%")
                                ->orWhere('products.slug', 'like', "%$search%")
                                ->orWhere('product_translations.name', 'like', "%$search%")
                                ->orWhere('product_translations.slug', 'like', "%$search%");
                        });
                });
        });
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function productId($id)
    {
        return $this->where('product_id', $id);
    }

    public function relatedProductId($id)
    {
        return $this->where('related_product_id', $id);
    }

    public function type($type)
    {
        return $this->where('type', (int) $type);
    }

    public function placement($placement)
    {
        if ($placement === null || $placement === '') {
            return $this;
        }

        return $this->where('placement', (int) $placement);
    }
}
