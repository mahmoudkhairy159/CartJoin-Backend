<?php

declare(strict_types=1);

namespace Modules\Promotion\App\Services;

use Modules\Promotion\App\Contracts\PromotionPriceResolverInterface;
use Modules\Promotion\App\DTOs\PromotionAdjustment;
use Modules\Promotion\App\Models\Promotion;

/**
 * Default PromotionPriceResolverInterface implementation.
 *
 * The queries below were moved verbatim out of
 * Modules\Pricing\App\Services\Stages\PromotionStage by 036-pricing-audit.
 * That audit is a dependency-direction refactor only, so every predicate, the
 * ordering, the payload key handling and the defaults are preserved exactly —
 * the computed quote for a given input must not change.
 *
 * KNOWN PRE-EXISTING DEFECT, deliberately carried over rather than fixed here:
 * the `status` predicate compares a string enum column
 * ('draft'|'active'|'ended'|'cancelled') against boolean true, so no promotion
 * ever matches. Correcting it to 'active' would make promotions start applying
 * for the first time — a real pricing-behaviour change, outside this audit's
 * scope. Reported to the human for a follow-up spec instead of being silently
 * changed under a refactor.
 */
class PromotionPriceResolver implements PromotionPriceResolverInterface
{
    public function resolve(
        int $tenantId,
        ?int $productId,
        \DateTimeInterface $evaluatedAt,
    ): ?PromotionAdjustment {
        $promotion = Promotion::query()
            ->where('tenant_id', $tenantId)
            ->where('status', true)
            ->where('starts_at', '<=', $evaluatedAt)
            ->where('ends_at', '>=', $evaluatedAt)
            ->orderByDesc('priority')
            ->first();

        if (! $promotion) {
            return null;
        }

        $isStackable = (bool) $this->payloadField($promotion, 'is_stackable', true);

        if (! $this->isProductEligible($promotion, $productId)) {
            return new PromotionAdjustment(
                promotionId: (int) $promotion->id,
                eligible: false,
                isStackable: $isStackable,
            );
        }

        $reward = $promotion->rewards()
            ->orderBy('id')
            ->first();

        if (! $reward) {
            return new PromotionAdjustment(
                promotionId: (int) $promotion->id,
                eligible: true,
                isStackable: $isStackable,
            );
        }

        return new PromotionAdjustment(
            promotionId: (int) $promotion->id,
            eligible: true,
            rewardType: (string) $reward->reward_type,
            rewardPayload: is_array($reward->payload_json) ? $reward->payload_json : [],
            isStackable: $isStackable,
        );
    }

    /**
     * Check whether the promotion targets specific products and, when it does,
     * verify the supplied product is among them. Promotions with no
     * product-targeting rules are considered eligible for all products.
     *
     * Targeting is stored in promotion_rules rows with condition_type = 'product'
     * and payload_json containing a 'product_id' key (or 'product_ids' array).
     */
    private function isProductEligible(Promotion $promotion, ?int $productId): bool
    {
        $productRules = $promotion->rules()
            ->where('condition_type', 'product')
            ->get();

        // No product-targeting rules → promotion applies to all products.
        if ($productRules->isEmpty()) {
            return true;
        }

        if ($productId === null) {
            return false;
        }

        foreach ($productRules as $rule) {
            $payload = is_array($rule->payload_json) ? $rule->payload_json : [];

            // Supports single product_id or an array of product_ids in payload.
            if (isset($payload['product_id']) && (int) $payload['product_id'] === $productId) {
                return true;
            }

            if (isset($payload['product_ids']) && in_array($productId, array_map('intval', (array) $payload['product_ids']), true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Read a key out of the promotion's payload_json, falling back to $default.
     */
    private function payloadField(Promotion $promotion, string $field, mixed $default = null): mixed
    {
        $json = $promotion->payload_json ?? null;

        return is_array($json) && array_key_exists($field, $json) ? $json[$field] : $default;
    }
}
