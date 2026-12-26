<?php

declare(strict_types=1);

namespace Modules\Wishlist\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Wishlist\App\Models\Wishlist;
use Modules\Wishlist\App\Models\WishlistItem;

interface WishlistItemRepositoryInterface
{
    public function hasSavedVariant(int $userId, int $tenantId, int $variantId): bool;

    public function variantBelongsToTenant(int $tenantId, int $variantId): bool;

    public function lockForAddition(Wishlist $wishlist, int $variantId): bool;

    public function item(Wishlist $wishlist, int $variantId, bool $withProduct = false, bool $lock = false): ?WishlistItem;

    public function itemCount(Wishlist $wishlist): int;

    public function add(Wishlist $wishlist, int $variantId): ?WishlistItem;

    public function page(Wishlist $wishlist, int $perPage, ?int $page): LengthAwarePaginator;

    public function variantIds(Wishlist $wishlist, int $limit): array;

    public function remove(WishlistItem $item): bool;
}
