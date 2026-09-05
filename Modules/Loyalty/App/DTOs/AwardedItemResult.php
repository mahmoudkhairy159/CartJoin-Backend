<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\DTOs;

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
