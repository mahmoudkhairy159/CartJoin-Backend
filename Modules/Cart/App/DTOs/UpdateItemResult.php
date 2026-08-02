<?php

declare(strict_types=1);

namespace Modules\Cart\App\DTOs;

use Modules\Cart\App\Models\CartItem;

/**
 * Result of an updateItem() call. Read once by the controller via
 * CartService::consumeUpdateResult() to attach quantity-clamping metadata.
 * Item is null when the line was removed (qty=0).
 */
final readonly class UpdateItemResult
{
    /**
     * @param  CartItem|null  $item  The updated item, or null when removed.
     * @param  array{requested: int, applied: int, available: int}|null  $adjustment  Non-null when quantity was soft-clamped.
     * @param  bool  $inventoryChecked  True if the inventory service was consulted.
     */
    public function __construct(
        public ?CartItem $item,
        public ?array $adjustment,
        public bool $inventoryChecked,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'item' => $this->item?->toArray(),
            'adjustment' => $this->adjustment,
            'inventory_checked' => $this->inventoryChecked,
        ];
    }
}
