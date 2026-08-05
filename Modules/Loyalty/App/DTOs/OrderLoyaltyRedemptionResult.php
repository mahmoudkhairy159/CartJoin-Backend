<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\DTOs;

final readonly class OrderLoyaltyRedemptionResult
{
    public function __construct(
        public int $points,
        public string $value,
        public string $orderRedemptionPublicId,
        public bool $wasReplay = false,
    ) {}

    public function toArray(): array
    {
        return [
            'points' => $this->points,
            'value' => $this->value,
            'order_redemption_public_id' => $this->orderRedemptionPublicId,
            'was_replay' => $this->wasReplay,
        ];
    }
}
