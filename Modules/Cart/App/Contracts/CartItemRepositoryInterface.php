<?php

declare(strict_types=1);

namespace Modules\Cart\App\Contracts;

use Illuminate\Support\Collection;
use Modules\Cart\App\Models\Cart;
use Modules\Cart\App\Models\CartItem;
use Modules\Product\App\Contracts\VendorOfferVisibilityInterface;
use Modules\Product\App\Models\ProductVariant;

interface CartItemRepositoryInterface
{
    public function findForBuyer(int $tenantId, int $userId, int $itemId): ?CartItem;

    public function lockLine(int $tenantId, int $cartId, int $itemId): ?CartItem;

    public function variant(int $tenantId, int $variantId): ?ProductVariant;

    public function canReorder(int $tenantId, int $variantId): bool;

    public function visibleProductIds(int $tenantId, array $productIds, VendorOfferVisibilityInterface $policy): array;

    public function lines(Cart $cart, bool $withProducts = false): Collection;

    public function lineCount(Cart $cart): int;

    public function quantity(Cart $cart, int $variantId, bool $lock = false): int;

    public function lockVariantLine(Cart $cart, int $variantId): ?CartItem;

    public function measuredLine(Cart $cart, int $variantId): ?CartItem;

    public function refreshedLine(CartItem $item): CartItem;

    public function addLine(Cart $cart, int $variantId, int $quantity): CartItem;

    public function setQuantity(CartItem $item, int $quantity): void;

    public function addQuantity(CartItem $item, int $quantity): CartItem;

    public function saveLinePrice(CartItem $item, array $attributes): void;

    public function removeLine(CartItem $item): bool;

    public function clearLines(Cart $cart): void;
}
