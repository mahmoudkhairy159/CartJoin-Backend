<?php

declare(strict_types=1);

namespace Modules\Coupon\App\DTOs;

/**
 * A redeemable coupon resolved for one tenant + code at a point in time,
 * carrying every field a price-computing consumer needs to score it.
 * Mirrors Modules\FlashSale\App\DTOs\FlashSalePrice.
 *
 * Monetary fields are strings, not floats: money is DECIMAL(10,2) end to end
 * and the consuming Pricing stage feeds them into bcmath-backed Money
 * arithmetic. Null means "not set", which the consumer treats as "no cap" /
 * "no minimum".
 *
 * `isStackable` defaults to true because `coupons` has no `is_stackable`
 * column today — CouponStage read `$coupon->is_stackable ?? true`, and this
 * DTO preserves that exact default.
 */
readonly class CouponDiscountCandidate
{
    public function __construct(
        public int $id,
        public string $code,
        public string $type,
        public string $value,
        public bool $isStackable = true,
        public ?string $maxDiscountAmount = null,
        public ?string $minOrderAmount = null,
    ) {}
}
