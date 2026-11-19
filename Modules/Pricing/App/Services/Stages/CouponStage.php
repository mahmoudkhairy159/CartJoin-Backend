<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Services\Stages;

use Modules\Coupon\App\Contracts\CouponPriceResolverInterface;
use Modules\Coupon\App\DTOs\CouponCartContext;
use Modules\Pricing\App\DTOs\Money;
use Modules\Pricing\App\DTOs\PriceContext;
use Modules\Pricing\App\DTOs\PriceQuote;

/**
 * Stage 5: apply a coupon discount.
 *
 * Requires ctx->couponCode and an authenticated user (guest coupons are out
 * of scope). One Pricing-owned stacking rule stays here: a prior
 * non-stackable promotion can suppress coupons outright
 * (source.promotion.suppresses_coupon) — that is a fact about the promotion,
 * not about the coupon.
 *
 * Everything else — validity window, usage caps, minimum order value,
 * product/category restrictions, first-order-only, the coupon's own
 * stackability, and the discount arithmetic for all three coupon types — is
 * the Coupon module's rulebook and is answered by a single
 * CouponPriceResolverInterface::resolveForCart() call (REQ-042-002,
 * REQ-042-005). This stage runs no eligibility logic of its own and holds no
 * dependency on Coupon's Eloquent models.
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

        if (($quote->source['flash_sale']['allows_stacking'] ?? true) === false) {
            return $quote->withSource('coupon', ['applied' => false, 'reason' => 'flash_sale_excludes_stacking']);
        }

        // Stacking: respect the prior promotion's suppression flag.
        $promotionSource = $quote->source['promotion'] ?? [];
        if (($promotionSource['suppresses_coupon'] ?? false) === true
            || ($quote->source['flash_sale']['allows_stacking'] ?? true) === false) {
            return $quote->withSource('coupon', [
                'applied' => false,
                'reason' => 'suppressed_by_non_stackable_promotion',
            ]);
        }

        $result = $this->couponResolver->resolveForCart($ctx->couponCode, $this->contextFor($quote, $ctx));

        if (! $result->eligible) {
            return $quote->withSource('coupon', array_filter([
                'applied' => false,
                'reason' => $result->reasonCode(),
                'coupon_code' => $result->code,
            ], fn ($value) => $value !== null));
        }

        // The resolver computed the discount against the running gross, so it
        // is already capped at that gross — clampToZero stays as belt-and-braces.
        $discount = new Money($result->discountAmount, $ctx->currency);
        $contractLimit = $quote->contractedDiscountLimit();
        if ($contractLimit !== null && bccomp($discount->amount, $contractLimit, 2) > 0) {
            return $quote->withSource('coupon', ['applied' => false, 'reason' => 'not_stackable']);
        }

        $newGross = $quote->gross->sub($discount)->clampToZero();
        $cumulativeDiscount = $quote->discount->add($discount);

        return $quote->withAmounts(
            gross: $newGross,
            discount: $cumulativeDiscount,
        )->withSource('coupon', [
            'applied' => true,
            'coupon_id' => $result->couponId,
            'coupon_code' => $result->code,
            'discount_amount' => $discount->amount,
            'type' => $result->type?->value,
            'rule' => 'compound',
        ]);
    }

    /**
     * Translate the running quote into the resolver's scalar cart context.
     *
     * The coupon is scored against the RUNNING gross (post flash-sale,
     * post-promotion), not the original base — preserving this stage's
     * historical compounding behaviour.
     *
     * The single-variant quote path carries no line-item catalogue data, so
     * product/category restrictions cannot be evaluated here; a restricted
     * coupon is resolved with an empty cart and refused. Cart's coupon port
     * supplies the line items for basket-level checkout pricing.
     */
    private function contextFor(PriceQuote $quote, PriceContext $ctx): CouponCartContext
    {
        return new CouponCartContext(
            tenantId: $ctx->tenantId,
            userId: $ctx->userId,
            subtotal: $quote->gross->amount,
            shippingTotal: '0.00',
            productIds: [],
            categoryIds: [],
            hasExistingDiscount: ! $quote->discount->isZero(),
            evaluatedAt: $ctx->evaluatedAt(),
            currencyCode: $ctx->currency,
        );
    }
}
