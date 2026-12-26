<?php

declare(strict_types=1);

namespace Modules\Wishlist\App\Services;

use Exception;
use Illuminate\Container\Container;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Cart\App\Contracts\CartServiceInterface;
use Modules\Settings\App\Contracts\FeaturePolicyServiceInterface;
use Modules\Wishlist\App\Contracts\WishlistItemRepositoryInterface;
use Modules\Wishlist\App\Contracts\WishlistRepositoryInterface;
use Modules\Wishlist\App\Contracts\WishlistServiceInterface;
use Modules\Wishlist\App\Exceptions\WishlistActionRejected;
use Modules\Wishlist\App\Exceptions\WishlistItemNotFoundException;
use Modules\Wishlist\App\Models\Wishlist;
use Modules\Wishlist\App\Models\WishlistItem;

class WishlistService extends BaseService implements WishlistServiceInterface
{
    public function __construct(
        private readonly WishlistRepositoryInterface $wishlistRepository,
        private readonly WishlistItemRepositoryInterface $wishlistItemRepository,
        private readonly Container $container,
        private readonly FeaturePolicyServiceInterface $featurePolicies,
    ) {}

    /** A cart resolution failure must leave saved items accessible. */
    protected function cartService(): CartServiceInterface
    {
        try {
            return $this->container->make(CartServiceInterface::class);
        } catch (\Throwable $e) {
            report($e);
            throw new WishlistActionRejected(__('wishlist::app.wishlist.items.cart-unavailable'), 0, $e);
        }
    }

    protected function getRepository(): WishlistRepositoryInterface
    {
        return $this->wishlistRepository;
    }

    public function getOrCreateForUser(int $userId, int $tenantId): Wishlist
    {
        return $this->wishlistRepository->forBuyer($tenantId, $userId);
    }

    public function hasSavedVariant(int $userId, int $tenantId, int $variantId): bool
    {
        return $this->wishlistItemRepository->hasSavedVariant($userId, $tenantId, $variantId);
    }

    public function canAddVariant(int $userId, int $tenantId, int $variantId): bool
    {
        if (! $this->wishlistItemRepository->variantBelongsToTenant($tenantId, $variantId)) {
            return false;
        }

        $this->featurePolicies->assertAvailable($tenantId, 'customer.wishlist.add', $userId);

        return true;
    }

    /** @return array{items: LengthAwarePaginator, variant_ids: list<int>} */
    public function list(Wishlist $wishlist, int $perPage, ?int $page = null): array
    {
        return [
            'items' => $this->wishlistItemRepository->page($wishlist, $perPage, $page),
            'variant_ids' => $this->wishlistItemRepository->variantIds($wishlist, (int) config('wishlist.max_items', 200)),
        ];
    }

    /**
     * Idempotent add with item-cap enforcement. The cap-check + insert run
     * inside a transaction to close the concurrent-overshoot race (the
     * UNIQUE(wishlist_id, variant_id) constraint already absorbs duplicates).
     *
     * @return array{0: WishlistItem, 1: bool} [item, wasCreated]
     *
     * @throws Exception when the item cap is reached.
     */
    public function addItem(Wishlist $wishlist, int $variantId): array
    {
        return DB::transaction(function () use ($wishlist, $variantId) {
            if (! $this->wishlistItemRepository->lockForAddition($wishlist, $variantId)) {
                throw new WishlistItemNotFoundException;
            }
            $this->featurePolicies->assertAvailable((int) $wishlist->tenant_id, 'customer.wishlist.add', (int) $wishlist->user_id);

            $existing = $this->wishlistItemRepository->item($wishlist, $variantId);
            if ($existing) {
                return [$existing, false];
            }

            $maxItems = (int) config('wishlist.max_items', 200);
            $currentCount = $this->wishlistItemRepository->itemCount($wishlist);
            if ($currentCount >= $maxItems) {
                throw new WishlistActionRejected(__('wishlist::app.wishlist.items.limit-reached'));
            }

            $item = $this->wishlistItemRepository->add($wishlist, $variantId);

            if (! $item) {
                throw new Exception(__('basemodule::app.create-failed'));
            }

            return [$item, true];
        });
    }

    /**
     * @throws WishlistItemNotFoundException when the variant is not in the wishlist.
     */
    public function removeItem(Wishlist $wishlist, int $variantId): bool
    {
        $item = $this->wishlistItemRepository->item($wishlist, $variantId);

        if (! $item) {
            throw new WishlistItemNotFoundException;
        }

        return $this->wishlistItemRepository->remove($item);
    }

    /**
     * @throws WishlistItemNotFoundException when the item is missing.
     * @throws Exception when the item is unavailable or the Cart port fails.
     */
    public function moveToCart(Wishlist $wishlist, int $variantId): bool
    {
        // The cart insert and the wishlist removal are one unit of work: a
        // failed delete after a successful add would otherwise leave the
        // variant in both the cart and the wishlist.
        return DB::transaction(function () use ($wishlist, $variantId) {
            $item = $this->wishlistItemRepository->item($wishlist, $variantId, withProduct: true, lock: true);

            if (! $item) {
                throw new WishlistItemNotFoundException;
            }

            if (! $item->isAvailable()) {
                throw new WishlistActionRejected(__('wishlist::app.wishlist.items.unavailable'));
            }

            // Cart port: get-or-create the buyer's cart, then add one unit.
            $cartService = $this->cartService();
            $cart = $cartService->getOrCreateForUser($wishlist->user_id, $wishlist->tenant_id);
            $cartService->addItem($cart, $variantId, 1);

            return $this->wishlistItemRepository->remove($item);
        });
    }
}
