<?php

declare(strict_types=1);

namespace Modules\Wishlist\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\Wishlist\App\Models\Wishlist;
use Modules\Wishlist\App\Models\WishlistItem;

interface WishlistServiceInterface extends BaseServiceInterface
{
    public function hasSavedVariant(int $userId, int $tenantId, int $variantId): bool;

    public function canAddVariant(int $userId, int $tenantId, int $variantId): bool;

    /**
     * Resolve (or create) the buyer's wishlist for the given tenant.
     */
    public function getOrCreateForUser(int $userId, int $tenantId): Wishlist;

    /**
     * @return array{items: LengthAwarePaginator, variant_ids: list<int>}
     */
    public function list(Wishlist $wishlist, int $perPage, ?int $page = null): array;

    /**
     * Add a variant to the wishlist. Idempotent — returns the existing
     * WishlistItem if the variant is already saved.
     *
     * @return array{0: WishlistItem, 1: bool} [item, wasCreated]
     */
    public function addItem(Wishlist $wishlist, int $variantId): array;

    /**
     * Remove a variant from the wishlist.
     *
     * @throws \Exception when the variant is not in the wishlist.
     */
    public function removeItem(Wishlist $wishlist, int $variantId): bool;

    /**
     * Move a saved variant into the buyer's cart (quantity = 1).
     * Removes the item from the wishlist on success.
     *
     * @throws \Exception when the item is missing, unavailable, or the Cart port fails.
     */
    public function moveToCart(Wishlist $wishlist, int $variantId): bool;
}
