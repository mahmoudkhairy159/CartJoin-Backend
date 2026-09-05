<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\DTOs;

final readonly class ReservationAllocationSummary
{
    public function __construct(
        public string $lotPublicId,
        public int $points,
    ) {}
}
