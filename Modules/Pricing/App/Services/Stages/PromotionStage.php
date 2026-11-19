<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Services\Stages;

use Modules\Pricing\App\DTOs\Money;
use Modules\Pricing\App\DTOs\PriceContext;
use Modules\Pricing\App\DTOs\PriceQuote;
use Modules\Product\App\Models\ProductVariant;
use Modules\Promotion\App\Contracts\PromotionPriceResolverInterface;
use Modules\Promotion\App\Enums\PromotionRewardKind;

/**
 * Stage 4: apply automatic promotion adjustments.
 *
 * Finds the highest-priority active promotion for the tenant whose rules target
 * the variant's product or apply order-wide, and applies its reward (percentage
 * or fixed amount off the running gross). Stacking matrix (research.md R4): if
 * the promotion is non-stackable it suppresses the later Coupon stage (recorded
 * in source so the resolver can check it).
 *
 * Delegates promotion lookup and product-targeting evaluation to
 * PromotionPriceResolverInterface (owned by the Promotion module) so this stage
 * carries no direct dependency on Promotion Eloquent models, nor on how
 * promotion_rules encodes targeting. The reward arithmetic stays here — that is
 * Pricing's domain.
 *
 * The variant → product lookup stays on this side of the boundary so that
 * Promotion needs no dependency on Modules\Product; Pricing already depends on
 * Product legitimately.
 */
class PromotionStage implements PriceStage
{
    public function __construct(
        private readonly PromotionPriceResolverInterface $promotionResolver,
    ) {}

    public function __invoke(PriceQuote $quote, PriceContext $ctx): PriceQuote
    {
        if (($quote->source['flash_sale']['allows_stacking'] ?? true) === false) {
            return $quote->withSource('promotion', ['applied' => false, 'reason' => 'flash_sale_excludes_stacking']);
        }

        $promotion = $this->promotionResolver->resolve(
            $ctx->tenantId,
            $this->resolveProductId($quote->variantId),
            $ctx->evaluatedAt(),
        );

        if (! $promotion) {
            return $quote->withSource('promotion', ['applied' => false]);
        }

        // Variant-level eligibility: the promotion carries product-targeting
        // rules and this variant's product is not among them.
        if (! $promotion->eligible) {
            return $quote->withSource('promotion', [
                'applied' => false,
                'promotion_id' => $promotion->promotionId,
                'reason' => 'variant_not_targeted',
            ]);
        }

        if ($promotion->rewardType === null) {
            return $quote->withSource('promotion', [
                'applied' => false,
                'promotion_id' => $promotion->promotionId,
                'reason' => 'no_eligible_reward',
            ]);
        }

        $discount = $this->computeDiscount(
            $quote->gross,
            $promotion->rewardType,
            $promotion->rewardPayload,
            $ctx->currency,
        );

        $contractLimit = $quote->contractedDiscountLimit();
        if ($discount->isZero() || ($contractLimit !== null && bccomp($discount->amount, $contractLimit, 2) > 0)) {
            return $quote->withSource('promotion', [
                'applied' => false,
                'promotion_id' => $promotion->promotionId,
            ]);
        }

        $newGross = $quote->gross->sub($discount)->clampToZero();
        $cumulativeDiscount = $quote->discount->add($discount);
        $isStackable = $promotion->isStackable;

        return $quote->withAmounts(
            gross: $newGross,
            discount: $cumulativeDiscount,
        )->withSource('promotion', [
            'applied' => true,
            'promotion_id' => $promotion->promotionId,
            'reward_type' => $promotion->rewardType,
            'discount_amount' => $discount->amount,
            'is_stackable' => $isStackable,
            'suppresses_coupon' => ! $isStackable,
            'rule' => 'compound',
        ]);
    }

    /**
     * Resolve the product owning this variant, or null when the variant is
     * missing. A null product means a product-targeted promotion cannot match.
     */
    private function resolveProductId(int $variantId): ?int
    {
        $productId = ProductVariant::query()->where('id', $variantId)->value('product_id');

        return $productId !== null ? (int) $productId : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function computeDiscount(Money $gross, string $type, array $payload, string $currency): Money
    {
        $kind = PromotionRewardKind::fromWire($type);
        $value = $kind->discountValue($payload);
        if ($value === null) {
            return Money::zero($currency);
        }

        if ($kind === PromotionRewardKind::Percentage) {
            return $gross->mul(bcdiv($value, '100', 6), 2);
        }

        if (($payload['currency'] ?? $currency) !== $currency) {
            return Money::zero($currency);
        }
        $discount = new Money($value, $currency);

        return $discount->cmp($gross) > 0 ? $gross : $discount;
    }
}
