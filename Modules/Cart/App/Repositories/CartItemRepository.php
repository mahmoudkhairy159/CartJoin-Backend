<?php

declare(strict_types=1);

namespace Modules\Cart\App\Repositories;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Cart\App\Contracts\CartItemRepositoryInterface;
use Modules\Cart\App\Models\Cart;
use Modules\Cart\App\Models\CartItem;
use Modules\Product\App\Contracts\VendorOfferVisibilityInterface;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;

class CartItemRepository extends CustomBaseRepository implements CartItemRepositoryInterface
{
    public function model(): string
    {
        return CartItem::class;
    }

    public function findForBuyer(int $tenantId, int $userId, int $itemId): ?CartItem
    {
        $item = CartItem::query()->whereKey($itemId)->where('tenant_id', $tenantId)
            ->with(['cart' => fn ($cart) => $cart->where('tenant_id', $tenantId)
                ->where('user_id', $userId)->active()])
            ->first();

        return $item?->cart ? $item : null;
    }

    public function lockLine(int $tenantId, int $cartId, int $itemId): ?CartItem
    {
        return CartItem::query()->whereKey($itemId)->where('tenant_id', $tenantId)
            ->where('cart_id', $cartId)->withTenantCatalog($tenantId)->lockForUpdate()->first();
    }

    public function variant(int $tenantId, int $variantId): ?ProductVariant
    {
        return ProductVariant::query()->where('tenant_id', $tenantId)
            ->with(['product' => fn ($query) => $query->where('tenant_id', $tenantId)])->find($variantId);
    }

    public function canReorder(int $tenantId, int $variantId): bool
    {
        return ProductVariant::query()->where('tenant_id', $tenantId)->whereKey($variantId)
            ->where('is_active', 1)->where('price', '>', 0)
            ->whereHas('product', fn ($query) => $query->where('tenant_id', $tenantId)->published())->exists();
    }

    public function visibleProductIds(int $tenantId, array $productIds, VendorOfferVisibilityInterface $policy): array
    {
        $products = Product::query()->where('products.tenant_id', $tenantId)->whereKey($productIds);

        return $policy->apply($products)->pluck('products.id')->all();
    }

    private function scoped(Cart $cart): HasMany
    {
        return $cart->items()->where('tenant_id', $cart->tenant_id);
    }

    public function lines(Cart $cart, bool $withProducts = false): Collection
    {
        return $this->scoped($cart)->when($withProducts, fn ($query) => $query->withTenantCatalog((int) $cart->tenant_id))
            ->orderBy('id')->get();
    }

    public function lineCount(Cart $cart): int
    {
        return $this->scoped($cart)->count();
    }

    public function quantity(Cart $cart, int $variantId, bool $lock = false): int
    {
        return (int) $this->scoped($cart)->where('variant_id', $variantId)
            ->when($lock, fn ($query) => $query->lockForUpdate())->value('quantity');
    }

    public function lockVariantLine(Cart $cart, int $variantId): ?CartItem
    {
        return $this->scoped($cart)->where('variant_id', $variantId)->lockForUpdate()->first();
    }

    public function measuredLine(Cart $cart, int $variantId): ?CartItem
    {
        return $this->scoped($cart)->where('variant_id', $variantId)->withTenantCatalog((int) $cart->tenant_id)->first();
    }

    public function refreshedLine(CartItem $item): CartItem
    {
        return CartItem::query()->where('tenant_id', $item->tenant_id)->where('cart_id', $item->cart_id)
            ->withTenantCatalog((int) $item->tenant_id, true)->findOrFail($item->id);
    }

    public function addLine(Cart $cart, int $variantId, int $quantity): CartItem
    {
        return CartItem::create([
            'cart_id' => $cart->id,
            'tenant_id' => $cart->tenant_id,
            'variant_id' => $variantId,
            'quantity' => $quantity,
            'unit_price' => 0,
            'line_total' => 0,
        ]);
    }

    public function setQuantity(CartItem $item, int $quantity): void
    {
        $item->forceFill(['quantity' => $quantity])->save();
    }

    public function addQuantity(CartItem $item, int $quantity): CartItem
    {
        $this->setQuantity($item, (int) $item->quantity + $quantity);

        return $item->refresh();
    }

    public function saveLinePrice(CartItem $item, array $attributes): void
    {
        $item->forceFill($attributes)->save();
    }

    public function removeLine(CartItem $item): bool
    {
        return (bool) $item->delete();
    }

    public function clearLines(Cart $cart): void
    {
        $this->scoped($cart)->delete();
    }

    protected function fileFields(): array
    {
        return [];
    }
}
