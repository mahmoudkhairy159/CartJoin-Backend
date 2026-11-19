<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Services;

use Illuminate\Support\Facades\DB;
use Modules\Coupon\App\Contracts\CouponPriceResolverInterface;
use Modules\Coupon\App\DTOs\CouponCartContext;
use Modules\Coupon\App\DTOs\CouponDiscountResult;
use Modules\Coupon\App\Enums\CouponRejectionReason;
use Modules\Coupon\App\Enums\CouponType;
use Modules\Coupon\App\Models\Coupon;
use Modules\Coupon\App\Repositories\CouponRedemptionRepository;

/**
 * REQ-042-002 / REQ-042-003 — the whole coupon rulebook, in one call.
 *
 * The shared cart quote and Pricing's standalone CouponStage run no eligibility
 * logic of their own; they get an eligible result with a computed discount
 * or a specific CouponRejectionReason.
 *
 * Evaluation order mirrors documentation/modules/coupon.md's "Eligibility
 * Checks" list, which is also the order the reason codes are documented in.
 * All money arithmetic is bcmath over DECIMAL(10,2) strings — never floats.
 */
class CouponPriceResolver implements CouponPriceResolverInterface
{
    public function __construct(
        private readonly CouponRedemptionRepository $redemptionRepository,
    ) {}

    public function resolveForCart(string $code, CouponCartContext $context): CouponDiscountResult
    {
        $evaluatedAt = $context->evaluatedAt();

        // 1. Tenant scope + code. A code valid in tenant A is simply absent
        //    in tenant B (constitution Principle I). The active-flag and
        //    window predicates are deliberately NOT folded into this query,
        //    so each can produce its own reason code.
        $coupon = Coupon::withoutActiveScope()
            ->where('tenant_id', $context->tenantId)
            ->where('code', strtoupper(trim($code)))
            ->first();

        if (! $coupon) {
            return CouponDiscountResult::rejected(CouponRejectionReason::NOT_FOUND);
        }

        $type = CouponType::tryFrom((string) $coupon->type);
        $isStackable = (bool) ($coupon->is_stackable ?? true);
        $reject = fn (CouponRejectionReason $reason) => CouponDiscountResult::rejected(
            $reason,
            (int) $coupon->id,
            (string) $coupon->code,
            $type,
            $isStackable,
        );

        // 2. Active flag.
        if (! $coupon->is_active) {
            return $reject(CouponRejectionReason::INACTIVE);
        }

        // 3. Validity window — not_started and expired are distinct reasons.
        if ($coupon->starts_at !== null && $coupon->starts_at->gt($evaluatedAt)) {
            return $reject(CouponRejectionReason::NOT_STARTED);
        }

        if ($coupon->ends_at !== null && $coupon->ends_at->lt($evaluatedAt)) {
            return $reject(CouponRejectionReason::EXPIRED);
        }

        // 4. Global usage cap.
        if ($coupon->usage_limit_global !== null
            && (int) $coupon->used_count >= (int) $coupon->usage_limit_global) {
            return $reject(CouponRejectionReason::USAGE_LIMIT_REACHED);
        }

        // 5. Per-user usage cap. Only pending/confirmed redemptions consume a
        //    slot — a released one reverts it (REQ-042-004).
        if ($coupon->usage_limit_per_user !== null && $context->userId !== null) {
            $used = $this->redemptionRepository->countConsumingForUser(
                (int) $coupon->id,
                $context->userId,
                $context->tenantId,
            );

            if ($used >= (int) $coupon->usage_limit_per_user) {
                return $reject(CouponRejectionReason::PER_USER_LIMIT_REACHED);
            }
        }

        if ($coupon->currency_id !== null
            && ($type === CouponType::FIXED || $coupon->min_order_amount !== null || $coupon->max_discount_amount !== null)
            && ! $this->currencyMatches($coupon, $context)) {
            return $reject(CouponRejectionReason::CURRENCY_MISMATCH);
        }

        $eligibleLines = $this->eligibleLines($coupon, $context);
        if ($eligibleLines === []) {
            return $reject(CouponRejectionReason::PRODUCT_NOT_ELIGIBLE);
        }
        if ($eligibleLines !== null && $type !== CouponType::FREE_SHIPPING) {
            $eligibleLines = array_filter($eligibleLines, static fn (array $line): bool => $line['allows_merchandise_discount'] ?? true);
            if ($eligibleLines === []) {
                return $reject(CouponRejectionReason::NOT_STACKABLE);
            }
        }

        $subtotal = $context->subtotal;
        $shipping = $context->shippingTotal;
        if ($eligibleLines !== null) {
            $subtotal = '0.00';
            $shipping = '0.00';
            foreach ($eligibleLines as $line) {
                $subtotal = bcadd($subtotal, $line['amount'], 2);
                $shipping = bcadd($shipping, $line['shipping'], 2);
            }
        }

        if ($coupon->min_order_amount !== null
            && bccomp($subtotal, (string) $coupon->min_order_amount, 2) < 0) {
            return $reject(CouponRejectionReason::BELOW_MINIMUM_ORDER);
        }

        // 9. First-order-only coupons.
        if ($coupon->first_order_only && ! $this->isFirstOrder($context)) {
            return $reject(CouponRejectionReason::FIRST_ORDER_ONLY);
        }

        // 10. Stacking. Per spec 042 Clarifications a stackable coupon SUMS
        //     with other discounts; a non-stackable one is refused outright
        //     once anything else has already discounted the cart.
        if ($context->promotionSuppressesCoupon || (! $isStackable && $context->hasExistingDiscount)) {
            return $reject(CouponRejectionReason::NOT_STACKABLE);
        }

        if ($type === null) {
            return $reject(CouponRejectionReason::ZERO_DISCOUNT);
        }

        [$discount, $shippingDiscount] = $this->computeDiscount($coupon, $type, $subtotal, $shipping);
        if ($eligibleLines !== null && $type !== CouponType::FREE_SHIPPING) {
            $capacity = '0.00';
            foreach ($eligibleLines as $line) {
                $capacity = bcadd($capacity, $line['merchandise_discount_cap'] ?? $line['amount'], 2);
            }
            $discount = $this->min($discount, $capacity);
        }

        if (bccomp($discount, '0.00', 2) === 0 && bccomp($shippingDiscount, '0.00', 2) === 0
            && ! ($type === CouponType::FREE_SHIPPING && $context->awaitingShipping)) {
            return $reject(CouponRejectionReason::ZERO_DISCOUNT);
        }

        return CouponDiscountResult::eligible(
            couponId: (int) $coupon->id,
            code: (string) $coupon->code,
            type: $type,
            discountAmount: $discount,
            shippingDiscountAmount: $shippingDiscount,
            isStackable: $isStackable,
            eligibleLineIds: $eligibleLines === null ? null : array_keys($eligibleLines),
        );
    }

    /**
     * REQ-042-003 — discount computation per type.
     *
     * @return array{0: string, 1: string} [goods discount, shipping discount]
     */
    private function computeDiscount(Coupon $coupon, CouponType $type, string $subtotal, string $shipping): array
    {
        $discount = match ($type) {
            // Percentage: value is a percent (10 = 10%). Scale 6 on the
            // factor then scale 2 on the product — the same arithmetic
            // CouponStage performed before this logic moved here, so the
            // computed quote for a given input is unchanged.
            CouponType::PERCENTAGE => bcmul($subtotal, bcdiv((string) $coupon->value, '100', 6), 2),

            // Fixed: a flat amount, never more than the subtotal, so the
            // order total can never go negative.
            CouponType::FIXED => $this->min((string) $coupon->value, $subtotal),

            // Free shipping discounts the shipping line only — see below.
            CouponType::FREE_SHIPPING => '0.00',
        };

        // max_discount_amount caps percentage coupons, the only unbounded
        // type (a fixed coupon is already its own cap).
        if ($type === CouponType::PERCENTAGE && $coupon->max_discount_amount !== null) {
            $discount = $this->min($discount, (string) $coupon->max_discount_amount);
        }

        // Never discount more than the goods are worth.
        $discount = $this->min($discount, $subtotal);

        $shippingDiscount = $type === CouponType::FREE_SHIPPING
            ? $this->max($shipping, '0.00')
            : '0.00';

        return [$this->max($discount, '0.00'), $shippingDiscount];
    }

    /**
     * Configured restrictions intersect on each line. Scalar pricing callers
     * retain the legacy verdict when they do not provide a line breakdown.
     */
    private function eligibleLines(Coupon $coupon, CouponCartContext $context): ?array
    {
        $restrictedProductIds = DB::table('coupon_products as cp')
            ->join('coupons as c', 'c.id', '=', 'cp.coupon_id')
            ->where('c.tenant_id', $context->tenantId)
            ->where('cp.coupon_id', $coupon->id)
            ->pluck('cp.product_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $restrictedCategoryIds = DB::table('coupon_categories as cc')
            ->join('coupons as c', 'c.id', '=', 'cc.coupon_id')
            ->where('c.tenant_id', $context->tenantId)
            ->where('cc.coupon_id', $coupon->id)
            ->pluck('cc.category_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($context->lines !== null) {
            return array_filter($context->lines, static fn (array $line): bool =>
                ($restrictedProductIds === [] || in_array($line['product_id'], $restrictedProductIds, true))
                && ($restrictedCategoryIds === [] || array_intersect($restrictedCategoryIds, $line['category_ids']) !== []));
        }

        return ($restrictedProductIds === [] || array_intersect($restrictedProductIds, $context->productIds) !== [])
            && ($restrictedCategoryIds === [] || array_intersect($restrictedCategoryIds, $context->categoryIds) !== [])
                ? null : [];
    }

    /**
     * Check 9: a first-order-only coupon requires the customer to have no
     * prior paid purchase or an in-flight first-order redemption in this store.
     */
    private function isFirstOrder(CouponCartContext $context): bool
    {
        if ($context->userId === null) {
            return true;
        }

        return ! $this->redemptionRepository->hasPaidPurchase($context->tenantId, $context->userId)
            && ! $this->redemptionRepository->hasFirstOrderReservation($context->tenantId, $context->userId);
    }

    private function currencyMatches(Coupon $coupon, CouponCartContext $context): bool
    {
        if ($context->currencyId !== null) {
            return (int) $coupon->currency_id === $context->currencyId;
        }

        return $context->currencyCode !== null && $coupon->currency?->code === $context->currencyCode;
    }

    private function min(string $a, string $b): string
    {
        return bcadd(bccomp($a, $b, 2) <= 0 ? $a : $b, '0', 2);
    }

    private function max(string $a, string $b): string
    {
        return bcadd(bccomp($a, $b, 2) >= 0 ? $a : $b, '0', 2);
    }
}
