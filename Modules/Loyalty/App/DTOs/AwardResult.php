<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\DTOs;

final readonly class AwardResult
{
    /**
     * @param  array<int, AwardedItemResult>  $items
     */
    public function __construct(
        public int $pointsAwarded,
        public ?int $transactionId,
        public ?int $lotId,
        public array $items,
        public bool $wasReplay = false,
    ) {}

    public function toArray(): array
    {
        return [
            'points_awarded' => $this->pointsAwarded,
            'transaction_id' => $this->transactionId,
            'lot_id' => $this->lotId,
            'was_replay' => $this->wasReplay,
        ];
    }
}

final readonly class AwardedItemResult
{
    public function __construct(
        public int $orderItemId,
        public int $points,
        public ?int $transactionId = null,
        public bool $eligible = true,
        public ?string $reason = null,
    ) {}
}
