<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Services;

use Illuminate\Support\Collection;
use Modules\Product\App\Models\Product;

/**
 * 079-multi-vendor-checkout: groups validated cart items by vendor_id ahead
 * of order creation, so one checkout can produce one Order per vendor
 * instead of a single order spanning every vendor in the cart.
 *
 * Grouping key is vendor_id alone (see research.md §3) — this project's
 * Product/CartItem schema has no secondary per-line dimension (e.g. a
 * fulfillment date) the way Edge's booking-rental domain does.
 */
class OrderGroupingService
{
    /**
     * @param  Collection  $cartItems  Cart items, ideally eager-loaded with
     *                                 `variant.product` (mirrors
     *                                 CheckoutService's own eager-load) —
     *                                 falls back to a direct Product lookup
     *                                 per item otherwise.
     * @return array<int|string, Collection> Keyed by vendor_id, or the
     *                                       string 'tenant' for products
     *                                       with no vendor (first-party
     *                                       catalog). Insertion-ordered by
     *                                       first appearance in the cart.
     */
    public function groupByVendor(Collection $cartItems): array
    {
        $groups = [];

        foreach ($cartItems as $item) {
            $vendorId = $this->resolveVendorId($item);
            $key = $vendorId ?? 'tenant';

            if (! isset($groups[$key])) {
                $groups[$key] = collect();
            }

            $groups[$key]->push($item);
        }

        return $groups;
    }

    protected function resolveVendorId($cartItem): ?int
    {
        $vendorId = $cartItem->variant?->product?->vendor_id;

        if ($vendorId !== null) {
            return (int) $vendorId;
        }

        $productId = $cartItem->variant?->product_id ?? $cartItem->product_id ?? null;

        if ($productId === null) {
            return null;
        }

        $resolved = Product::whereKey($productId)->value('vendor_id');

        return $resolved === null ? null : (int) $resolved;
    }
}
