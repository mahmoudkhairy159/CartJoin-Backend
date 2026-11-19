<?php

declare(strict_types=1);

namespace Modules\Order\App\DTOs;

final readonly class PaidOrderBasisData
{
    /** @param list<PaidOrderItemBasisData> $items */
    public function __construct(
        public int $schemaVersion,
        public array $items,
        public string $paidShipping,
        public string $shippingLoyaltyDiscount,
    ) {}

    public function hasExactPaidAmounts(): bool
    {
        return $this->schemaVersion >= 2;
    }
}
