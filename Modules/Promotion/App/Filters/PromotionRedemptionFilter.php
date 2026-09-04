<?php

declare(strict_types=1);

namespace Modules\Promotion\App\Filters;

use EloquentFilter\ModelFilter;

class PromotionRedemptionFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereHas('promotion', function ($q) use ($search) {
                $q->whereLike('name', "%$search%");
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

    public function promotionId($id)
    {
        return $this->where('promotion_id', $id);
    }

    public function userId($id)
    {
        return $this->where('user_id', $id);
    }

    public function orderId($id)
    {
        return $this->where('order_id', $id);
    }

    public function amountRange($range): static
    {
        if (is_array($range) && count($range) === 2) {
            return $this->whereBetween('discount_amount', $range);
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
