<?php

declare(strict_types=1);

namespace Modules\Review\App\Filters;

use EloquentFilter\ModelFilter;

class ReviewFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('title', "%$search%")
                ->orWhereLike('body', "%$search%")
                ->orWhereHas('user', function ($q) use ($search) {
                    $q->whereLike('name', "%$search%")
                        ->orWhereLike('email', "%$search%");
                });
        });
    }

    public function status($status)
    {
        return $this->where('status', $status);
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function productId($id)
    {
        return $this->where('product_id', $id);
    }

    public function userId($id)
    {
        return $this->where('user_id', $id);
    }

    public function rating($rating)
    {
        return $this->where('rating', $rating);
    }

    public function isVerifiedPurchase($value)
    {
        return $this->where('is_verified_purchase', (bool) $value);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
