<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Filters;

use App\Support\ListDateRange;
use EloquentFilter\ModelFilter;
use Modules\Coupon\App\Enums\CouponTypeCode;

class CouponFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('code', "%$search%")
                ->orWhereTranslationLike('name', "%$search%")
                ->orWhereTranslationLike('slug', "%$search%")
                ->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('code', "%$search%");
                });
        });
    }

    public function type($type): static
    {
        return $this->where('type', CouponTypeCode::tryFromWire($type)?->value ?? 0);
    }

    public function tenantId($id): static
    {
        return $this->where('tenant_id', $id);
    }

    public function isActive($value = true): static
    {
        return $this->where('is_active', $value);
    }

    public function active($value = true): static
    {
        if ($value) {
            return $this->where(function ($q) {
                $q->where('is_active', true)
                    ->where(function ($q) {
                        $q->whereNull('starts_at')->orWhere('starts_at', '<=', now());
                    })
                    ->where(function ($q) {
                        $q->whereNull('ends_at')->orWhere('ends_at', '>=', now());
                    });
            });
        }

        return $this->where('is_active', false);
    }

    public function firstOrderOnly($value = true): static
    {
        return $this->where('first_order_only', $value);
    }

    public function isStackable($value = true): static
    {
        return $this->where('is_stackable', $value);
    }

    /**
     * Coupons whose window has closed — the natural counterpart to active(),
     * and what a tenant admin needs to prune stale campaigns.
     */
    public function expired($value = true): static
    {
        if ($value) {
            return $this->whereNotNull('ends_at')->where('ends_at', '<', now());
        }

        return $this->where(function ($q) {
            $q->whereNull('ends_at')->orWhere('ends_at', '>=', now());
        });
    }

    public function valueRange($range): static
    {
        if (is_array($range) && count($range) === 2) {
            return $this->whereBetween('value', $range);
        }

        return $this;
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            ListDateRange::apply($this, $dates);
        }

        return $this;
    }
}
