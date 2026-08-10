<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\DTOs;

/**
 * Delivered order data carrying explicit tenant + per-item allocations.
 * Consumers never pass Eloquent models across the module boundary.
 */
final readonly class DeliveredOrderData
{
    /**
     * @param  array<int, DeliveredOrderItemData>  $items
     */
    public function __construct(
        public int $tenantId,
        public int $orderId,
        public int $userId,
        public int $currencyId,
        public array $items,
        public bool $isFirstOrder = false,
        public ?string $sourceEventKey = null,
    ) {}
}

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
    ) {}
}
