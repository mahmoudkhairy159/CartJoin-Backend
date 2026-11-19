<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Filters;

use EloquentFilter\ModelFilter;
use Illuminate\Database\Query\Builder;

class CouponRedemptionFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereHas('coupon', function ($q) use ($search) {
                $q->whereLike('code', "%$search%")
                    ->orWhereTranslationLike('name', "%$search%");
            });
        });
    }

    public function couponId($id): static
    {
        return $this->where('coupon_id', $id);
    }

    public function tenantId($id): static
    {
        return $this->where('tenant_id', $id);
    }

    public function userId($id): static
    {
        return $this->where('user_id', $id);
    }

    public function orderId($id): static
    {
        return $this->where(fn ($query) => $query->where('order_id', $id)
            ->orWhereExists(fn (Builder $orders) => $orders->selectRaw('1')->from('orders')
                ->where('orders.id', $id)
                ->whereColumn('orders.tenant_id', 'coupon_redemptions.tenant_id')
                ->whereColumn('orders.invoice_id', 'coupon_redemptions.invoice_id')));
    }

    public function invoiceId($id): static
    {
        return $this->where(fn ($query) => $query->where('invoice_id', $id)
            ->orWhereExists(fn (Builder $orders) => $orders->selectRaw('1')->from('orders')
                ->where('orders.invoice_id', $id)
                ->whereColumn('orders.tenant_id', 'coupon_redemptions.tenant_id')
                ->whereColumn('orders.id', 'coupon_redemptions.order_id')));
    }

    public function status($status): static
    {
        return $this->where('status', $status);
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
