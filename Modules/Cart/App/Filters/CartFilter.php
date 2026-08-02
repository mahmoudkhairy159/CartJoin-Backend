<?php

declare(strict_types=1);

namespace Modules\Cart\App\Filters;

use EloquentFilter\ModelFilter;

class CartFilter extends ModelFilter
{
    public function search($search): static
    {
        $safe = addcslashes((string) $search, '%_');

        return $this->where(function ($q) use ($safe) {
            $q->whereLike('coupon_code', "%{$safe}%")
                ->orWhereHas('user', function ($q) use ($safe) {
                    $q->whereLike('name', "%{$safe}%")
                        ->orWhereLike('email', "%{$safe}%")
                        ->orWhereLike('phone', "%{$safe}%");
                })
                ->orWhereHas('tenant', function ($q) use ($safe) {
                    $q->whereTranslationLike('name', "%{$safe}%")
                        ->orWhereLike('code', "%{$safe}%");
                });
        });
    }

    public function tenantId($id): static
    {
        return $this->where('tenant_id', $id);
    }

    public function userId($id): static
    {
        return $this->where('user_id', $id);
    }

    public function couponId($id): static
    {
        return $this->where('coupon_id', $id);
    }

    public function currencyId($id): static
    {
        return $this->where('currency_id', $id);
    }

    public function amountRange($range): static
    {
        if (is_array($range) && count($range) === 2) {
            return $this->whereBetween('grand_total', $range);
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
