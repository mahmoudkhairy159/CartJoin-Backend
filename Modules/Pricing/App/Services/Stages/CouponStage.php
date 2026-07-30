<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Services\Stages;

use Modules\Coupon\App\Contracts\CouponPriceResolverInterface;
use Modules\Coupon\App\DTOs\CouponDiscountCandidate;
use Modules\Pricing\App\DTOs\Money;
use Modules\Pricing\App\DTOs\PriceContext;
use Modules\Pricing\App\DTOs\PriceQuote;

/**
 * Stage 5: apply a coupon discount after eligibility checks.
 *
 * Requires ctx->couponCode and an authenticated user (guest coupons are out
 * of scope). Stacking matrix (research.md R4): skipped if a prior
 * non-stackable promotion suppressed coupons (source.promotion.suppresses_coupon)
 * OR the coupon itself is non-stackable and a discount already applied.
 *
 * Delegates lookup to CouponPriceResolverInterface (owned by the Coupon module)
 * so this stage carries no direct dependency on Coupon Eloquent models. The
 * discount arithmetic and the stacking decisions stay here — that is Pricing's
 * domain.
 */
class CouponStage implements PriceStage
{
    public function __construct(
        private readonly CouponPriceResolverInterface $couponResolver,
    ) {}

    public function __invoke(PriceQuote $quote, PriceContext $ctx): PriceQuote
    {
        // No coupon requested.
        if (! $ctx->couponCode) {
            return $quote->withSource('coupon', ['applied' => false, 'reason' => 'no_code']);
        }

        // Guest users cannot redeem coupons in MVP.
        if (! $ctx->userId) {
            return $quote->withSource('coupon', ['applied' => false, 'reason' => 'guest']);
        }

        // Stacking: respect the prior promotion's suppression flag.
        $promotionSource = $quote->source['promotion'] ?? [];
        if (($promotionSource['suppresses_coupon'] ?? false) === true) {
            return $quote->withSource('coupon', [
                'applied' => false,
                'reason' => 'suppressed_by_non_stackable_promotion',
            ]);
        }

        $coupon = $this->couponResolver->resolve($ctx->couponCode, $ctx->tenantId, $ctx->evaluatedAt());
        if (! $coupon) {
            return $quote->withSource('coupon', ['applied' => false, 'reason' => 'invalid_or_expired']);
        }

        // Coupon non-stackable and a discount already applied → skip.
        $isStackable = $coupon->isStackable;
        if (! $isStackable && ! $quote->discount->isZero()) {
            return $quote->withSource('coupon', [
                'applied' => false,
                'reason' => 'non_stackable_and_discount_already_applied',
                'coupon_code' => $coupon->code,
            ]);
        }

        $discount = $this->computeCouponDiscount($coupon, $quote->gross, $ctx->currency);
        if ($discount->isZero()) {
            return $quote->withSource('coupon', [
                'applied' => false,
                'reason' => 'zero_discount',
                'coupon_code' => $coupon->code,
            ]);
        }

        // Cap at max_discount_amount when set.
        if (! empty($coupon->maxDiscountAmount)) {
            $cap = new Money($coupon->maxDiscountAmount, $ctx->currency);
            if ($discount->cmp($cap) > 0) {
                $discount = $cap;
            }
        }

        // Enforce min_order_amount when set.
        if (! empty($coupon->minOrderAmount)) {
            $min = new Money($coupon->minOrderAmount, $ctx->currency);
            if ($quote->gross->cmp($min) < 0) {
                return $quote->withSource('coupon', [
                    'applied' => false,
                    'reason' => 'below_min_order_amount',
                    'coupon_code' => $coupon->code,
                ]);
            }
        }

        $newGross = $quote->gross->sub($discount)->clampToZero();
        $cumulativeDiscount = $quote->discount->add($discount);

        return $quote->withAmounts(
            gross: $newGross,
            discount: $cumulativeDiscount,
        )->withSource('coupon', [
            'applied' => true,
            'coupon_id' => $coupon->id,
            'coupon_code' => $coupon->code,
            'discount_amount' => $discount->amount,
            'type' => $coupon->type,
            'rule' => 'compound',
        ]);
    }

    private function computeCouponDiscount(CouponDiscountCandidate $coupon, Money $gross, string $currency): Money
    {
        // 'percentage' type: value is a percent (e.g. 10 = 10%).
        if ($coupon->type === 'percentage') {
            $factor = bcdiv($coupon->value, '100', 6);

            return $gross->mul($factor, 2);
        }

        // 'fixed' type: value is a flat currency amount.
        if ($coupon->type === 'fixed') {
            return new Money($coupon->value, $currency);
        }

        return Money::zero($currency);
    }
}
