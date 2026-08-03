<?php

declare(strict_types=1);

namespace Modules\Promotion\App\Services;

use Illuminate\Database\Eloquent\Builder;
use Modules\Promotion\App\Contracts\PromotionPriceResolverInterface;
use Modules\Promotion\App\DTOs\PromotionAdjustment;
use Modules\Promotion\App\Enums\PromotionStatus;
use Modules\Promotion\App\Models\Promotion;

/**
 * Default PromotionPriceResolverInterface implementation.
 *
 * Originally moved out of PromotionStage by 036-pricing-audit. The status
 * predicate was fixed in 046-promotion to use the PromotionStatus enum value
 * instead of the boolean true that MySQL's enum index would mis-resolve.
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
            ->where('status', PromotionStatus::ACTIVE)
            // starts_at/ends_at are nullable: a null bound means "open ended"
            // on that side, so an always-on promotion must still resolve.
            ->where(function (Builder $q) use ($evaluatedAt): void {
                $q->whereNull('starts_at')->orWhere('starts_at', '<=', $evaluatedAt);
            })
            ->where(function (Builder $q) use ($evaluatedAt): void {
                $q->whereNull('ends_at')->orWhere('ends_at', '>=', $evaluatedAt);
            })
            // id is the tiebreak so two promotions at the same priority resolve
            // deterministically (newest wins) instead of by storage order.
            ->orderByDesc('priority')
            ->orderByDesc('id')
            ->first();

        if (! $promotion) {
            return null;
        }

        $isStackable = (bool) $promotion->is_stackable;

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
}
