<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\DTOs;

final readonly class RedemptionReservationResult
{
    /**
     * @param  array<int, ReservationAllocationSummary>  $allocations
     */
    public function __construct(
        public string $reservationPublicId,
        public int $reservedPoints,
        public string $reservedValue,
        public string $expiresAt,
        public string $payableRemainder,
        public array $allocations,
        public bool $wasReplay = false,
    ) {}

    public function toArray(): array
    {
        return [
            'reservation_public_id' => $this->reservationPublicId,
            'reserved_points' => $this->reservedPoints,
            'reserved_value' => $this->reservedValue,
            'expires_at' => $this->expiresAt,
            'payable_remainder' => $this->payableRemainder,
            'was_replay' => $this->wasReplay,
        ];
    }
}

final readonly class ReservationAllocationSummary
{
    public function __construct(
        public string $lotPublicId,
        public int $points,
    ) {}
}
