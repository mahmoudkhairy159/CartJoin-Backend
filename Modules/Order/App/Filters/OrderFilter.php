<?php

declare(strict_types=1);

namespace Modules\Order\App\Filters;

use EloquentFilter\ModelFilter;

class OrderFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('order_number', "%$search%")
                ->orWhereLike('coupon_code', "%$search%")
                ->orWhereHas('user', function ($q) use ($search) {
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

    public function status($status)
    {
        return $this->where('status', $status);
    }

    public function paymentStatus($status)
    {
        return $this->where('payment_status', $status);
    }

    public function shippingStatus($status)
    {
        return $this->where('shipping_status', $status);
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function userId($id)
    {
        return $this->where('user_id', $id);
    }

    public function currencyId($id)
    {
        return $this->where('currency_id', $id);
    }

    public function couponId($id)
    {
        return $this->where('coupon_id', $id);
    }

    /**
     * Restrict to orders containing at least one item owned by this vendor.
     *
     * Orders carry no `vendor_id` column — ownership is derived through
     * `order_items.product_id → products.vendor_id` (module doc §4). This
     * filter exists because the vendor surface has no other way to scope its
     * listing: a filter key with no matching method here is silently ignored
     * by EloquentFilter, which would return the tenant's entire order book.
     */
    /**
     * Orders containing at least one line owned by this vendor.
     *
     * Ownership comes from the immutable `order_items.vendor_id` snapshot
     * frozen at checkout (AUTH-001), not from a live join to `products`: a
     * product that later changes vendor — or is deleted — must not retroactively
     * grant or revoke a vendor's access to an order it genuinely sold. The
     * snapshot is also indexed (`order_items_tenant_vendor_idx`), so this is
     * a cheaper predicate than the nested product join it replaces.
     *
     * The `whereNull` branch is a backwards-compatibility fallback for rows
     * written before `order_items.vendor_id` was populated; it resolves those
     * legacy lines through the product as before. New lines always carry the
     * snapshot, so the fallback matches nothing going forward.
     */
    public function vendorId($vendorId)
    {
        return $this->whereHas('items', function ($q) use ($vendorId) {
            $q->where(function ($scoped) use ($vendorId) {
                $scoped->where('vendor_id', $vendorId)
                    ->orWhere(function ($legacy) use ($vendorId) {
                        $legacy->whereNull('vendor_id')
                            ->whereHas('product', fn ($p) => $p->where('vendor_id', $vendorId));
                    });
            });
        });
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
