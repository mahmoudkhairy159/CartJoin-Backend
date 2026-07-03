<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Services\Stages;

use Modules\Pricing\App\DTOs\Money;
use Modules\Pricing\App\DTOs\PriceContext;
use Modules\Pricing\App\DTOs\PriceQuote;
use Modules\Product\App\Models\ProductVariant;
use Modules\Promotion\App\Models\Promotion;

/**
 * Stage 4: apply automatic promotion adjustments.
 *
 * Finds the highest-priority active promotion for the tenant whose rules
 * (payload_json) target the variant or order-wide, and applies its reward
 * (percentage or fixed amount off the running gross). Stacking matrix
 * (research.md R4): if the promotion is non-stackable it suppresses the
 * later Coupon stage (recorded in source so the resolver can check it).
 *
 * @todo refactor when Modules\Promotion ships PromotionResolverInterface —
 *       replace the direct Promotion/PromotionRule/PromotionReward query
 *       with a contract call.
 */
class PromotionStage implements PriceStage
{
    public function __invoke(PriceQuote $quote, PriceContext $ctx): PriceQuote
    {
        $promotion = Promotion::query()
            ->where('tenant_id', $ctx->tenantId)
            ->where('status', true)
            ->where('starts_at', '<=', $ctx->evaluatedAt())
            ->where('ends_at', '>=', $ctx->evaluatedAt())
            ->orderByDesc('priority')
            ->first();

        if (! $promotion) {
            return $quote->withSource('promotion', ['applied' => false]);
        }

        // Variant-level eligibility: if the promotion has product-targeting rules,
        // only apply when this variant's product is among the targeted products.
        if (! $this->isVariantEligible($promotion, $quote->variantId)) {
            return $quote->withSource('promotion', [
                'applied' => false,
                'promotion_id' => $promotion->id,
                'reason' => 'variant_not_targeted',
            ]);
        }

        $reward = $this->resolveReward($promotion);
        if ($reward === null) {
            return $quote->withSource('promotion', [
                'applied' => false,
                'promotion_id' => $promotion->id,
                'reason' => 'no_eligible_reward',
            ]);
        }

        $discount = $this->computeDiscount($quote->gross, $reward, $ctx->currency);

        if ($discount->isZero()) {
            return $quote->withSource('promotion', [
                'applied' => false,
                'promotion_id' => $promotion->id,
            ]);
        }

        $newGross = $quote->gross->sub($discount)->clampToZero();
        $cumulativeDiscount = $quote->discount->add($discount);
        $isStackable = (bool) $this->payloadField($promotion, 'is_stackable', true);

        return $quote->withAmounts(
            gross: $newGross,
            discount: $cumulativeDiscount,
        )->withSource('promotion', [
            'applied' => true,
            'promotion_id' => $promotion->id,
            'reward_type' => $reward['reward_type'],
            'discount_amount' => $discount->amount,
            'is_stackable' => $isStackable,
            'suppresses_coupon' => ! $isStackable,
            'rule' => 'compound',
        ]);
    }

    /**
     * Check whether the promotion targets specific products and, when it does,
     * verify this variant's product is among them. Promotions with no
     * product-targeting rules are considered eligible for all variants.
     *
     * Targeting is stored in promotion_rules rows with condition_type = 'product'
     * and payload_json containing a 'product_id' key (or 'product_ids' array).
     */
    private function isVariantEligible(Promotion $promotion, int $variantId): bool
    {
        $productRules = $promotion->rules()
            ->where('condition_type', 'product')
            ->get();

        // No product-targeting rules → promotion applies to all products.
        if ($productRules->isEmpty()) {
            return true;
        }

        $productId = ProductVariant::query()->where('id', $variantId)->value('product_id');

        if ($productId === null) {
            return false;
        }

        foreach ($productRules as $rule) {
            $payload = is_array($rule->payload_json) ? $rule->payload_json : [];

            // Supports single product_id or an array of product_ids in payload.
            if (isset($payload['product_id']) && (int) $payload['product_id'] === (int) $productId) {
                return true;
            }

            if (isset($payload['product_ids']) && in_array((int) $productId, array_map('intval', (array) $payload['product_ids']), true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{reward_type:string,payload:array<string,mixed>}|null
     */
    private function resolveReward(Promotion $promotion): ?array
    {
        $reward = $promotion->rewards()
            ->orderBy('id')
            ->first();

        if (! $reward) {
            return null;
        }

        return [
            'reward_type' => (string) $reward->reward_type,
            'payload' => is_array($reward->payload_json) ? $reward->payload_json : [],
        ];
    }

    /**
     * @param  array{reward_type:string,payload:array<string,mixed>}  $reward
     */
    private function computeDiscount(Money $gross, array $reward, string $currency): Money
    {
        $payload = $reward['payload'];
        $type = $reward['reward_type'];

        // Convention: 'percentage' reward carries `value` as a percent (e.g. 10 = 10%).
        if ($type === 'percentage' && isset($payload['value'])) {
            $factor = bcdiv((string) $payload['value'], '100', 6);

            return $gross->mul($factor, 2);
        }

        // 'fixed' reward carries `amount` as a flat currency amount.
        if ($type === 'fixed' && isset($payload['amount'])) {
            return new Money((string) $payload['amount'], $currency);
        }

        return Money::zero($currency);
    }

    /**
     * @param  array<string,mixed>|null  $json
     */
    private function payloadField(?object $promotion, string $field, mixed $default = null): mixed
    {
        if (! $promotion) {
            return $default;
        }

        $json = $promotion->payload_json ?? null;

        return is_array($json) && array_key_exists($field, $json) ? $json[$field] : $default;
    }
}
