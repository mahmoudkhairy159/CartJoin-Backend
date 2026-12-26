<?php

declare(strict_types=1);

namespace Modules\Promotion\App\Services;

use Modules\Promotion\App\Contracts\PromotionPriceResolverInterface;
use Modules\Promotion\App\Contracts\PromotionRepositoryInterface;
use Modules\Promotion\App\DTOs\PromotionAdjustment;
use Modules\Promotion\App\Enums\PromotionConditionKind;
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
    public function __construct(private readonly PromotionRepositoryInterface $promotions) {}

    public function resolve(
        int $tenantId,
        ?int $productId,
        \DateTimeInterface $evaluatedAt,
    ): ?PromotionAdjustment {
        $promotion = $this->promotions->activeAt($tenantId, $evaluatedAt);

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

        $reward = $promotion->rewards->first();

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

    private function isProductEligible(Promotion $promotion, ?int $productId): bool
    {
        $productRules = $promotion->rules;
        foreach ($productRules as $rule) {
            if (($rule->condition_kind ?? PromotionConditionKind::fromWire($rule->condition_type)) !== PromotionConditionKind::Product) {
                // A line quote has no basket or category context to prove these conditions.
                return false;
            }
        }

        if ($productRules->isEmpty()) {
            return true;
        }

        if ($productId === null) {
            return false;
        }

        foreach ($productRules as $rule) {
            $payload = is_array($rule->payload_json) ? $rule->payload_json : [];

            $ids = $payload['product_ids'] ?? [];
            if (! is_array($ids)) {
                continue;
            }
            $ids[] = $payload['product_id'] ?? null;
            foreach ($ids as $id) {
                if ((is_int($id) || is_string($id)) && filter_var($id, FILTER_VALIDATE_INT) === $productId) {
                    return true;
                }
            }
        }

        return false;
    }
}
