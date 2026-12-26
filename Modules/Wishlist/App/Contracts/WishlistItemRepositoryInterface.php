<?php

declare(strict_types=1);

namespace Modules\Wishlist\App\Contracts;

use Modules\Wishlist\App\Models\Wishlist;
use Modules\Wishlist\App\Models\WishlistItem;

interface WishlistItemRepositoryInterface
{
    public function hasSavedVariant(int $userId, int $tenantId, int $variantId): bool;

    public function variantBelongsToTenant(int $tenantId, int $variantId): bool;

    public function lockForAddition(Wishlist $wishlist, int $variantId): bool;

    public function item(Wishlist $wishlist, int $variantId, bool $withProduct = false): ?WishlistItem;

    public function itemCount(Wishlist $wishlist): int;

    public function add(Wishlist $wishlist, int $variantId): ?WishlistItem;
}
