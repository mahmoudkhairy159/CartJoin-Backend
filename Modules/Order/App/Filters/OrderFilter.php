<?php

declare(strict_types=1);

namespace Modules\Order\App\Filters;

use App\Support\ListDateRange;
use Modules\Order\App\Enums\ShippingStatusCode;
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Order\App\Enums\OrderStatusCode;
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
        return $this->where('status', OrderStatusCode::tryFromWire($status)?->value ?? 0);
    }

    public function paymentStatus($status)
    {
        return $this->where('payment_status', PaymentStatusCode::tryFromWire($status)?->value ?? 0);
    }

    public function shippingStatus($status)
    {
        return $this->where('shipping_status', ShippingStatusCode::tryFromWire($status)?->value ?? 0);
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
     * Orders owned by this vendor.
     *
     * `orders.vendor_id` is the source of truth: checkout creates exactly one
     * order per vendor group, so an order belongs to at most one vendor
     * (NULL = tenant/platform-owned lines). The column is a snapshot frozen
     * at checkout, never a live join to `products`, so a product that later
     * changes vendor cannot retroactively grant or revoke access (AUTH-001).
     * Indexed by `(tenant_id, vendor_id)`.
     */
    public function vendorId($vendorId)
    {
        return $this->where('orders.vendor_id', $vendorId);
    }

    /** Orders containing at least one line of the given product (admin product detail → Orders tab). */
    public function productId($productId)
    {
        return $this->whereHas('items', function ($q) use ($productId) {
            $q->where('product_id', (int) $productId);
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
            ListDateRange::apply($this, $dates);
        }

        return $this;
    }
}
