<?php

declare(strict_types=1);

namespace Modules\Cart\App\DTOs;

use Modules\Cart\App\Models\CartItem;

/**
 * Result of an addItem() call. Read once by the controller via
 * CartService::consumeAddResult() to pick 201 vs 200 and attach
 * quantity-clamping metadata.
 */
final readonly class AddItemResult
{
    /**
     * @param  CartItem  $item  The created or updated cart item.
     * @param  bool  $wasCreated  True if a brand-new line was created (→ 201).
     * @param  array{requested: int, applied: int, available: int}|null  $adjustment  Non-null when quantity was soft-clamped.
     * @param  bool  $inventoryChecked  True if the inventory service was consulted.
     */
    public function __construct(
        public CartItem $item,
        public bool $wasCreated,
        public ?array $adjustment,
        public bool $inventoryChecked,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'item' => $this->item->toArray(),
            'was_created' => $this->wasCreated,
            'adjustment' => $this->adjustment,
            'inventory_checked' => $this->inventoryChecked,
        ];
    }
}
