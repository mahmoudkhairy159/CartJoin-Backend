<?php

declare(strict_types=1);

namespace Modules\Coupon\App\DTOs;

use Modules\Coupon\App\Enums\CouponRejectionReason;
use Modules\Coupon\App\Models\CouponRedemption;

/**
 * The outcome of an attempted redemption at order placement.
 *
 * Redemption can fail for two different kinds of reason and the caller must
 * be able to tell them apart:
 *   - the coupon is no longer eligible (`reason` set) — show the customer why;
 *   - the coupon was eligible a moment ago but a concurrent order took the
 *     last usage slot (`USAGE_LIMIT_REACHED`) — a race, not a stale cart.
 */
final readonly class CouponRedemptionResult
{
    private function __construct(
        public bool $redeemed,
        public ?CouponRedemption $redemption,
        public ?CouponRejectionReason $reason,
        public string $discountAmount,
    ) {}

    public static function redeemed(CouponRedemption $redemption, string $discountAmount): self
    {
        return new self(true, $redemption, null, $discountAmount);
    }

    public static function refused(CouponRejectionReason $reason): self
    {
        return new self(false, null, $reason, '0.00');
    }

    public function reasonCode(): ?string
    {
        return $this->reason?->value;
    }
}
