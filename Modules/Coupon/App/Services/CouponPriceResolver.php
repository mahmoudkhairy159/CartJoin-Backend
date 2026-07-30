<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Services;

use Modules\Coupon\App\Contracts\CouponPriceResolverInterface;
use Modules\Coupon\App\DTOs\CouponDiscountCandidate;
use Modules\Coupon\App\Models\Coupon;

/**
 * Default CouponPriceResolverInterface implementation.
 *
 * The query below was moved verbatim out of
 * Modules\Pricing\App\Services\Stages\CouponStage::resolveCoupon() by
 * 036-pricing-audit. That audit is a dependency-direction refactor only, so
 * every predicate and the null-handling are preserved exactly — the computed
 * quote for a given input must not change.
 *
 * Monetary fields keep their DECIMAL(10,2) string representation (Eloquent's
 * decimal:2 cast) rather than being coerced to float, so the consumer's bcmath
 * arithmetic and its `empty()` guards behave identically to before.
 */
class CouponPriceResolver implements CouponPriceResolverInterface
{
    public function resolve(
        string $code,
        int $tenantId,
        \DateTimeInterface $evaluatedAt,
    ): ?CouponDiscountCandidate {
        $coupon = Coupon::query()
            ->where('tenant_id', $tenantId)
            ->where('code', $code)
            ->where('is_active', true)
            ->where(function ($q) use ($evaluatedAt) {
                $q->whereNull('starts_at')->orWhere('starts_at', '<=', $evaluatedAt);
            })
            ->where(function ($q) use ($evaluatedAt) {
                $q->whereNull('ends_at')->orWhere('ends_at', '>=', $evaluatedAt);
            })
            ->where(function ($q) {
                $q->whereNull('usage_limit_global')
                    ->orWhereColumn('used_count', '<', 'usage_limit_global');
            })
            ->first();

        if (! $coupon) {
            return null;
        }

        return new CouponDiscountCandidate(
            id: (int) $coupon->id,
            code: (string) $coupon->code,
            type: (string) $coupon->type,
            value: (string) $coupon->value,
            // `coupons` has no is_stackable column; preserve the stage's
            // historical `?? true` default rather than inventing a schema change.
            isStackable: (bool) ($coupon->is_stackable ?? true),
            maxDiscountAmount: $coupon->max_discount_amount !== null
                ? (string) $coupon->max_discount_amount
                : null,
            minOrderAmount: $coupon->min_order_amount !== null
                ? (string) $coupon->min_order_amount
                : null,
        );
    }
}
