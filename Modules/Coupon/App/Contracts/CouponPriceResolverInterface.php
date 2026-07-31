<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Contracts;

use Modules\Coupon\App\DTOs\CouponCartContext;
use Modules\Coupon\App\DTOs\CouponDiscountResult;

/**
 * The single contract price-computing consumers use to redeem a coupon
 * (today: Modules\Pricing's CouponStage, Modules\Cart's coupon port).
 *
 * Owned by Coupon, the module that owns the rules — mirroring
 * Modules\FlashSale\App\Contracts\FlashSalePriceResolverInterface. Consumers
 * depend on this interface instead of importing Coupon's Eloquent models, so
 * Coupon can change its schema without breaking them (REQ-042-005,
 * constitution Principle II).
 *
 * Only scalars and Coupon-owned DTOs cross the boundary: the contract must
 * not reference Pricing's PriceContext/Money or Cart's Cart, which would
 * invert the dependency direction.
 */
interface CouponPriceResolverInterface
{
    /**
     * Resolve a coupon code against a cart context and return a COMPLETE
     * verdict in one call (REQ-042-002).
     *
     * Every eligibility rule is evaluated here — active flag, validity
     * window, global usage cap, per-user usage cap, minimum order value,
     * product/category restrictions, first-order-only, and stackability —
     * plus the discount computation for all three coupon types
     * (REQ-042-003). The caller runs no eligibility logic of its own; it
     * either applies `discountAmount`/`shippingDiscountAmount` or surfaces
     * `reason`.
     */
    public function resolveForCart(string $code, CouponCartContext $context): CouponDiscountResult;
}
