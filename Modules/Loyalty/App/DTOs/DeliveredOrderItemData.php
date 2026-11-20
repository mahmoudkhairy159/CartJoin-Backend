<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\DTOs;

final readonly class DeliveredOrderItemData
{
    public function __construct(
        public int $orderItemId,
        public ?int $productId,
        public ?int $categoryId,
        public ?int $brandId,
        public ?int $vendorId,
        public int $quantity,
        public string $unitPrice,
        public string $lineTotal,
        public string $taxAmount = '0.00',
        public string $discountAmount = '0.00',
        public string $loyaltyDiscountAmount = '0.00',
        public ?string $paidLineTotal = null,
        public string $orderDiscountAmount = '0.00',
        public array $categoryIds = [],
    ) {}
}
