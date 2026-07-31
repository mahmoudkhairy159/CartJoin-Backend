<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Contracts;

use Modules\Coupon\App\DTOs\CouponCartContext;
use Modules\Coupon\App\DTOs\CouponRedemptionResult;
use Modules\Coupon\App\Models\CouponRedemption;

/**
 * REQ-042-004 — the pending → confirmed → released redemption lifecycle.
 *
 * Order/Payment call these as their own state machines advance; the usage
 * counters are maintained here so the accounting lives with the coupon
 * rules rather than being duplicated per consumer.
 */
interface CouponRedemptionServiceInterface
{
    /**
     * Redeem a coupon at order placement, RE-VALIDATING eligibility first.
     *
     * This is the entry point order placement must use. documentation/
     * modules/coupon.md makes checkout re-validation the module's central
     * invariant — "Coupon eligibility is always re-validated at checkout,
     * never trusted from cart state alone... the invariant that kills
     * stale-coupon exploits". A coupon that expired, was deactivated, or hit
     * its cap while sitting in the customer's cart must not discount the
     * order, and the refusal carries the reason so placement can be blocked
     * with a message rather than silently repriced.
     */
    public function redeem(
        string $code,
        CouponCartContext $context,
        ?int $orderId = null,
    ): CouponRedemptionResult;

    /**
     * Reserve a usage slot for an ALREADY-VALIDATED coupon. Returns null when
     * the global cap was exhausted by a concurrent redemption.
     *
     * Prefer redeem() — this is the lower-level primitive it is built on, and
     * calling it directly skips the re-validation invariant above.
     */
    public function recordPending(
        int $couponId,
        int $tenantId,
        ?int $userId,
        ?int $orderId,
        string $discountAmount,
    ): ?CouponRedemption;

    /**
     * Payment succeeded — the reserved slot becomes permanent.
     */
    public function confirm(CouponRedemption $redemption): CouponRedemption;

    /**
     * Payment failed / order cancelled — give the slot back so the coupon's
     * global and per-user caps are not burned.
     */
    public function release(CouponRedemption $redemption): CouponRedemption;
}
