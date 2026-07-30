<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Contracts;

use Modules\Coupon\App\DTOs\CouponDiscountCandidate;

/**
 * Read contract exposing redeemable coupons to price-computing consumers
 * (today: Modules\Pricing's CouponStage).
 *
 * Owned by Coupon, the module that owns the data — mirroring
 * Modules\FlashSale\App\Contracts\FlashSalePriceResolverInterface. Consumers
 * depend on this interface instead of importing Coupon's Eloquent models, so
 * Coupon can change its schema without breaking them (constitution
 * Principle II).
 *
 * Only scalars cross the boundary: the contract must not reference Pricing's
 * PriceContext, which would invert the dependency direction.
 */
interface CouponPriceResolverInterface
{
    /**
     * Resolve an active, in-window, not-globally-exhausted coupon for the given
     * tenant and code, or null when no such coupon exists.
     *
     * Per-user redemption limits and first-order-only eligibility are NOT
     * evaluated here — CouponStage does not check them today either, and adding
     * them would change pricing behaviour.
     */
    public function resolve(
        string $code,
        int $tenantId,
        \DateTimeInterface $evaluatedAt,
    ): ?CouponDiscountCandidate;
}
