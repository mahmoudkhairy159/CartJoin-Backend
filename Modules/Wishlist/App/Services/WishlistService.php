<?php

declare(strict_types=1);

namespace Modules\Wishlist\App\Services;

use Exception;
use Illuminate\Container\Container;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Cart\App\Contracts\CartServiceInterface;
use Modules\Product\App\Models\ProductVariant;
use Modules\Settings\App\Contracts\FeaturePolicyServiceInterface;
use Modules\Wishlist\App\Contracts\WishlistServiceInterface;
use Modules\Wishlist\App\Exceptions\WishlistItemNotFoundException;
use Modules\Wishlist\App\Models\Wishlist;
use Modules\Wishlist\App\Models\WishlistItem;
use Modules\Wishlist\App\Repositories\WishlistItemRepository;
use Modules\Wishlist\App\Repositories\WishlistRepository;

class WishlistService extends BaseService implements WishlistServiceInterface
{
    public function __construct(
        private readonly WishlistRepository $wishlistRepository,
        private readonly WishlistItemRepository $wishlistItemRepository,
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
            throw new Exception(__('wishlist::app.wishlist.items.cart-unavailable'), 0, $e);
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

    /** @return array{items: LengthAwarePaginator, variant_ids: list<int>} */
    public function list(Wishlist $wishlist, int $perPage): array
    {
        $items = $wishlist->items()
            ->with(['variant.product.vendor', 'variant.product.translations', 'variant.image'])
            ->latest('added_at')
            ->orderByDesc('id')
            ->paginate($perPage);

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
        $variant = ProductVariant::with('product')->find($variantId);
        if (
            ! $variant
            || ! $variant->product
            || (int) $variant->tenant_id !== (int) $wishlist->tenant_id
            || (int) $variant->product->tenant_id !== (int) $wishlist->tenant_id
        ) {
            throw new WishlistItemNotFoundException;
        }

        return DB::transaction(function () use ($wishlist, $variantId) {
            $this->featurePolicies->assertAvailable((int) $wishlist->tenant_id, 'customer.wishlist.add', (int) $wishlist->user_id);

            $existing = $this->itemQuery($wishlist, $variantId)->first();
            if ($existing) {
                return [$existing, false];
            }

            $maxItems = (int) config('wishlist.max_items', 200);
            $currentCount = $this->itemQuery($wishlist)->count();
            if ($currentCount >= $maxItems) {
                throw new Exception(__('wishlist::app.wishlist.items.limit-reached'));
            }

            $item = $this->wishlistItemRepository->createOne([
                'wishlist_id' => $wishlist->id,
                'tenant_id' => $wishlist->tenant_id,
                'variant_id' => $variantId,
            ]);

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
        $item = $this->itemQuery($wishlist, $variantId)->first();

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
            $item = $this->itemQuery($wishlist, $variantId)
                ->with('variant.product')
                ->first();

            if (! $item) {
                throw new WishlistItemNotFoundException;
            }

            if (! $item->isAvailable()) {
                throw new Exception(__('wishlist::app.wishlist.items.unavailable'));
            }

            // Cart port: get-or-create the buyer's cart, then add one unit.
            // Cart-layer exceptions propagate (message forwarded by the controller).
            $cartService = $this->cartService();
            $cart = $cartService->getOrCreateForUser($wishlist->user_id, $wishlist->tenant_id);
            $cartService->addItem($cart, $variantId, 1);

            return (bool) $item->delete();
        });
    }

    /**
     * Build a WishlistItem query scoped to the wishlist AND its tenant
     * (defense-in-depth per Constitution Principle I). When $variantId is
     * provided, scopes further to that variant.
     */
    protected function itemQuery(Wishlist $wishlist, ?int $variantId = null): Builder
    {
        $query = WishlistItem::query()
            ->where('wishlist_id', $wishlist->id)
            ->where('tenant_id', $wishlist->tenant_id);

        if ($variantId !== null) {
            $query->where('variant_id', $variantId);
        }

        return $query;
    }
}
