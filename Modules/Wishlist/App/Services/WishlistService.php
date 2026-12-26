<?php

declare(strict_types=1);

namespace Modules\Wishlist\App\Services;

use Exception;
use Illuminate\Container\Container;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Cart\App\Contracts\CartServiceInterface;
use Modules\Settings\App\Contracts\FeaturePolicyServiceInterface;
use Modules\Wishlist\App\Contracts\WishlistItemRepositoryInterface;
use Modules\Wishlist\App\Contracts\WishlistServiceInterface;
use Modules\Wishlist\App\Exceptions\WishlistActionRejected;
use Modules\Wishlist\App\Exceptions\WishlistItemNotFoundException;
use Modules\Wishlist\App\Models\Wishlist;
use Modules\Wishlist\App\Models\WishlistItem;
use Modules\Wishlist\App\Repositories\WishlistRepository;

class WishlistService extends BaseService implements WishlistServiceInterface
{
    public function __construct(
        private readonly WishlistRepository $wishlistRepository,
        private readonly WishlistItemRepositoryInterface $wishlistItemRepository,
        private readonly Container $container,
        private readonly FeaturePolicyServiceInterface $featurePolicies,
    ) {}

    /**
     * Resolve the Cart port lazily so that list/add/remove work even before
     * the Cart module ships a concrete binding (only move-to-cart needs it).
     *
     * @throws Exception when no Cart binding exists (Cart module not implemented).
     */
    protected function cartService(): CartServiceInterface
    {
        try {
            return $this->container->make(CartServiceInterface::class);
        } catch (\Throwable $e) {
            report($e);
            throw new WishlistActionRejected(__('wishlist::app.wishlist.items.cart-unavailable'), 0, $e);
        }
    }

    protected function getRepository(): CustomBaseRepository
    {
        return $this->wishlistRepository;
    }

    public function getOrCreateForUser(int $userId, int $tenantId): Wishlist
    {
        return Wishlist::firstOrCreate([
            'user_id' => $userId,
            'tenant_id' => $tenantId,
        ]);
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
        $items = $wishlist->items()
            ->with(['variant.product.vendor', 'variant.product.translations', 'variant.image'])
            ->latest('added_at')
            ->orderByDesc('id')
            ->paginate($perPage, page: $page);

        // Product cards only need membership, including variants from other pages.
        $variantIds = $wishlist->items()
            ->orderBy('id')
            ->limit((int) config('wishlist.max_items', 200))
            ->pluck('variant_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        return ['items' => $items, 'variant_ids' => $variantIds];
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

        return (bool) $item->delete();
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
            $item = $this->wishlistItemRepository->item($wishlist, $variantId, withProduct: true);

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

            return (bool) $item->delete();
        });
    }
}
