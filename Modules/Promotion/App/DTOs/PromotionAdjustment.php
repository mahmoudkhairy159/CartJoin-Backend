<?php

declare(strict_types=1);

namespace Modules\Promotion\App\DTOs;

/**
 * The highest-priority active promotion for a tenant, already evaluated for
 * product eligibility, with its first reward attached.
 * Mirrors Modules\FlashSale\App\DTOs\FlashSalePrice.
 *
 * The consumer needs to distinguish four outcomes, each of which it reports
 * differently in the price quote's `source.promotion` metadata:
 *   - no promotion at all                    → resolver returns null
 *   - promotion found, product not targeted  → $eligible === false
 *   - promotion found, but no reward rows    → $rewardType === null
 *   - promotion applies                      → $rewardType + $rewardPayload
 *
 * Computing the actual discount from $rewardType/$rewardPayload stays with the
 * consumer: money arithmetic is Pricing's domain, not Promotion's.
 *
 * `isStackable` defaults to true because `promotions` has no payload_json
 * column today — PromotionStage read `payload_json['is_stackable']` with a
 * `true` default, and this DTO preserves that exact behaviour.
 */
readonly class PromotionAdjustment
{
    /**
     * @param  array<string, mixed>  $rewardPayload
     */
    public function __construct(
        public int $promotionId,
        public bool $eligible,
        public ?string $rewardType = null,
        public array $rewardPayload = [],
        public bool $isStackable = true,
    ) {}
}
