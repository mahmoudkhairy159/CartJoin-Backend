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
        public ?string $qualifiedAt = null,
    ) {}
}
