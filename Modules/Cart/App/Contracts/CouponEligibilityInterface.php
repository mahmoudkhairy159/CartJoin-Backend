<?php

declare(strict_types=1);

namespace Modules\Cart\App\Contracts;

use Modules\Cart\App\Models\Cart;

/**
 * Lazy port for coupon eligibility. The Cart module does NOT bind this in
 * its own ServiceProvider — the Coupon module ships the binding when its
 * implementation lands. Until then, CartService resolves it lazily out of
 * the container and throws FeatureUnavailableException on resolution
 * failure, mapping to a 422 "coupon-unavailable" response.
 */
interface CouponEligibilityInterface
{
    /**
     * Resolve a coupon by code within a tenant, applying all eligibility
     * rules (active status, validity window, usage limits, min order,
     * product/category restrictions, first-order-only). Returns the Coupon
     * model (or a struct with at least ->id) when valid, null otherwise.
     *
     * @return object|null
     */
    public function findValidByCode(int $tenantId, string $code);

    /**
     * Compute the coupon discount for the given cart, as a decimal string
     * (e.g. "10.00"). Cart applies this to cart.coupon_discount and folds
     * it into discount_total during recalculation.
     */
    public function computeDiscount(Cart $cart): string;
}
