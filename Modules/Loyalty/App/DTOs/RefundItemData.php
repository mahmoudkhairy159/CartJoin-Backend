<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\DTOs;

final readonly class RefundItemData
{
    public function __construct(
        public ?int $refundItemId,
        public int $orderItemId,
        public int $quantity,
        public int $originalQuantity,
        public string $amount,
        public string $taxAmount = '0.00',
    ) {}
}
