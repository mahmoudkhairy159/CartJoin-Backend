<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Contracts;

use Modules\Coupon\App\DTOs\CouponCartContext;
use Modules\Coupon\App\DTOs\CouponDiscountResult;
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
     * Reserve one use of the checkout's evaluated quote in the same
     * transaction that issued the invoice.
     */
    public function reserveForInvoice(
        int $tenantId,
        int $userId,
        int $invoiceId,
        CouponDiscountResult $quote,
        int $currencyId,
    ): CouponRedemptionResult;

    /** Reconcile pending usage against the invoice and its benefiting orders. */
    public function reconcileForInvoice(int $tenantId, int $invoiceId): void;

    /**
     * Redeem a coupon at order placement, RE-VALIDATING eligibility first.
     *
     * For callers with a standalone order. Invoice checkout evaluates its
     * authoritative quote and uses reserveForInvoice() instead.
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
