<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Services\Stages;

use Modules\Coupon\App\Models\Coupon;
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
 * @todo refactor when Modules\Coupon ships CouponResolverInterface — replace
 *       the direct Coupon query with a contract call.
 */
class CouponStage implements PriceStage
{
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

        $coupon = $this->resolveCoupon($ctx);
        if (! $coupon) {
            return $quote->withSource('coupon', ['applied' => false, 'reason' => 'invalid_or_expired']);
        }

        // Coupon non-stackable and a discount already applied → skip.
        $isStackable = (bool) ($coupon->is_stackable ?? true);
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
        if (! empty($coupon->max_discount_amount)) {
            $cap = new Money((string) $coupon->max_discount_amount, $ctx->currency);
            if ($discount->cmp($cap) > 0) {
                $discount = $cap;
            }
        }

        // Enforce min_order_amount when set.
        if (! empty($coupon->min_order_amount)) {
            $min = new Money((string) $coupon->min_order_amount, $ctx->currency);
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

    private function resolveCoupon(PriceContext $ctx): ?Coupon
    {
        return Coupon::query()
            ->where('tenant_id', $ctx->tenantId)
            ->where('code', $ctx->couponCode)
            ->where('is_active', true)
            ->where(function ($q) use ($ctx) {
                $q->whereNull('starts_at')->orWhere('starts_at', '<=', $ctx->evaluatedAt());
            })
            ->where(function ($q) use ($ctx) {
                $q->whereNull('ends_at')->orWhere('ends_at', '>=', $ctx->evaluatedAt());
            })
            ->where(function ($q) {
                $q->whereNull('usage_limit_global')
                    ->orWhereColumn('used_count', '<', 'usage_limit_global');
            })
            ->first();
    }

    private function computeCouponDiscount(Coupon $coupon, Money $gross, string $currency): Money
    {
        // 'percentage' type: value is a percent (e.g. 10 = 10%).
        if ($coupon->type === 'percentage') {
            $factor = bcdiv((string) $coupon->value, '100', 6);

            return $gross->mul($factor, 2);
        }

        // 'fixed' type: value is a flat currency amount.
        if ($coupon->type === 'fixed') {
            return new Money((string) $coupon->value, $currency);
        }

        return Money::zero($currency);
    }
}
