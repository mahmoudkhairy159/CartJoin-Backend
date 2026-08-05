<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\DTOs;

final readonly class RefundLoyaltyResult
{
    public function __construct(
        public int $redemptionRestoredPoints,
        public string $redemptionRestoredValue,
        public int $earnedReversedPoints,
        public bool $cappedAtFloor,
        public bool $wasReplay = false,
    ) {}

    public function toArray(): array
    {
        return [
            'redemption_restored_points' => $this->redemptionRestoredPoints,
            'redemption_restored_value' => $this->redemptionRestoredValue,
            'earned_reversed_points' => $this->earnedReversedPoints,
            'capped_at_floor' => $this->cappedAtFloor,
            'was_replay' => $this->wasReplay,
        ];
    }
}
