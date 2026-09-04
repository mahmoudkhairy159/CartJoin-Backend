<?php

declare(strict_types=1);

namespace Modules\Wishlist\App\Filters;

use EloquentFilter\ModelFilter;

class WishlistFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereHas('user', function ($q) use ($search) {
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

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function userId($id)
    {
        return $this->where('user_id', $id);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
