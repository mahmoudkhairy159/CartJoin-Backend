<?php

declare(strict_types=1);

namespace Modules\Wishlist\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Product\App\Models\ProductVariant;
use Modules\Wishlist\App\Contracts\WishlistItemRepositoryInterface;
use Modules\Wishlist\App\Models\Wishlist;
use Modules\Wishlist\App\Models\WishlistItem;

class WishlistItemRepository extends CustomBaseRepository implements WishlistItemRepositoryInterface
{
    public function page(Wishlist $wishlist, int $perPage, ?int $page): LengthAwarePaginator
    {
        $tenantId = $wishlist->tenant_id;

        return $this->items($wishlist)->with([
            'variant' => fn ($variant) => $variant->where('product_variants.tenant_id', $tenantId),
            'variant.product' => fn ($product) => $product->where('products.tenant_id', $tenantId),
            'variant.product.vendor', 'variant.product.translations', 'variant.image',
        ])->latest('added_at')->orderByDesc('id')->paginate($perPage, page: $page);
    }

    /** Product cards need membership across the full list, including other pages. */
    public function variantIds(Wishlist $wishlist, int $limit): array
    {
        return $this->items($wishlist)->orderBy('id')->limit($limit)
            ->pluck('variant_id')->map(static fn ($id): int => (int) $id)->all();
    }

    public function remove(WishlistItem $item): bool
    {
        // A model listener may veto the deletion without throwing. Propagate
        // the failure so the caller's transaction rolls back any cart insert.
        return $item->delete() ?: throw new \RuntimeException('Could not remove the saved item.');
    }

    public function model(): string
    {
        return WishlistItem::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    public function lockForAddition(Wishlist $wishlist, int $variantId): bool
    {
        // Serialize cap checks on the same list, including two simultaneous first additions.
        $owner = Wishlist::query()->whereKey($wishlist->id)->where('user_id', $wishlist->user_id)
            ->where('tenant_id', $wishlist->tenant_id)->lockForUpdate()->first(['id']);

        return $owner !== null && $this->tenantVariant((int) $wishlist->tenant_id, $variantId)
            ->lockForUpdate()->first(['product_variants.id']) !== null;
    }

    public function hasSavedVariant(int $userId, int $tenantId, int $variantId): bool
    {
        return WishlistItem::query()->where('tenant_id', $tenantId)->where('variant_id', $variantId)
            ->whereHas('wishlist', fn (Builder $list) => $list->where('user_id', $userId)->where('tenant_id', $tenantId))
            ->exists();
    }

    public function variantBelongsToTenant(int $tenantId, int $variantId): bool
    {
        return $this->tenantVariant($tenantId, $variantId)->exists();
    }

    private function tenantVariant(int $tenantId, int $variantId): Builder
    {
        return ProductVariant::query()
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->where('product_variants.id', $variantId)
            ->where('product_variants.tenant_id', $tenantId)
            ->where('products.tenant_id', $tenantId);
    }

    public function item(Wishlist $wishlist, int $variantId, bool $withProduct = false, bool $lock = false): ?WishlistItem
    {
        return $this->items($wishlist)->where('variant_id', $variantId)
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())
            ->when($withProduct, fn (Builder $query) => $query->with('variant.product'))->first();
    }

    public function itemCount(Wishlist $wishlist): int
    {
        return $this->items($wishlist)->count();
    }

    public function add(Wishlist $wishlist, int $variantId): ?WishlistItem
    {
        return $this->createOne([
            'wishlist_id' => $wishlist->id, 'tenant_id' => $wishlist->tenant_id, 'variant_id' => $variantId,
        ]) ?: null;
    }

    private function items(Wishlist $wishlist): Builder
    {
        return WishlistItem::query()->where('wishlist_id', $wishlist->id)->where('tenant_id', $wishlist->tenant_id);
    }
}
