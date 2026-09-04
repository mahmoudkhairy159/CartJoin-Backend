<?php

declare(strict_types=1);

namespace Modules\Wishlist\App\Filters;

use EloquentFilter\ModelFilter;

class WishlistItemFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereHas('variant', function ($q) use ($search) {
                $q->whereLike('sku', "%$search%")
                    ->orWhereTranslationLike('name', "%$search%")
                    ->orWhereHas('product', function ($q) use ($search) {
                        $q->whereLike('sku', "%$search%")
                            ->orWhereLike('slug', "%$search%")
                            ->orWhereTranslationLike('name', "%$search%");
                    });
            })
                ->orWhereHas('wishlist.user', function ($q) use ($search) {
                    $q->whereLike('name', "%$search%")
                        ->orWhereLike('email', "%$search%")
                        ->orWhereLike('phone', "%$search%");
                })
                ->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('code', "%$search%");
                });
        });
    }

    public function wishlistId($id)
    {
        return $this->where('wishlist_id', $id);
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function variantId($id)
    {
        return $this->where('variant_id', $id);
    }
}
