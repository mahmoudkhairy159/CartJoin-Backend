<?php

declare(strict_types=1);

namespace Modules\Cart\App\Repositories;

use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Cart\App\Contracts\CartRepositoryInterface;
use Modules\Cart\App\Models\Cart;
use Modules\Cart\App\Models\CartItem;
use Modules\Order\App\Models\Order;

class CartRepository extends CustomBaseRepository implements CartRepositoryInterface
{
    public function model(): string
    {
        return Cart::class;
    }

    public function lockForBuyerMutation(int $tenantId, int $userId, int $cartId): ?Cart
    {
        if (! DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first(['id'])) {
            return null;
        }

        return Cart::query()->where('tenant_id', $tenantId)->where('user_id', $userId)
            ->whereKey($cartId)->lockForUpdate()->first();
    }

    public function deleteExpiredForTenant(int $tenantId): void
    {
        Cart::query()->where('tenant_id', $tenantId)->expired()->select('id')
            ->chunkById(200, static function ($carts) use ($tenantId): void {
                // A buyer may renew a cart between selecting the batch and deleting it.
                Cart::query()->where('tenant_id', $tenantId)->expired()
                    ->whereKey($carts->modelKeys())->delete();
            });
    }

    public function findActiveForBuyer(int $tenantId, int $userId): ?Cart
    {
        return Cart::query()->where('tenant_id', $tenantId)->where('user_id', $userId)
            ->active()->first();
    }

    public function orderItemsForBuyer(int $tenantId, int $userId, int $orderId): Collection
    {
        $order = Order::query()->where('tenant_id', $tenantId)
            ->where('user_id', $userId)->whereKey($orderId)->firstOrFail();

        return $order->items()->where('tenant_id', $tenantId)->orderBy('variant_id')->get(['variant_id', 'quantity']);
    }

    public function measurementSnapshot(int $tenantId, int $userId): ?array
    {
        $cart = Cart::query()->where('tenant_id', $tenantId)->where('user_id', $userId)
            ->where('expires_at', '>', now())->with(['items' => fn ($query) => $query
            ->where('tenant_id', $tenantId)->withTenantCatalog($tenantId)])->first();
        if (! $cart || $cart->items->isEmpty()) {
            return null;
        }
        $vendors = [];
        foreach ($cart->items as $item) {
            $variant = $item->variant;
            $product = $variant?->product;
            if (! $variant || ! $product || (int) $variant->tenant_id !== $tenantId
                || (int) $product->tenant_id !== $tenantId) {
                return null;
            }
            $vendor = $product->vendor_id === null ? null : (int) $product->vendor_id;
            $vendors[$vendor === null ? 'tenant' : (string) $vendor] = $vendor;
        }

        return ['cart_id' => (int) $cart->id, 'user_id' => (int) $cart->user_id, 'vendor_ids' => array_values($vendors)];
    }

    public function lockTenant(int $tenantId): void
    {
        DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->firstOrFail();
    }

    public function lockedCart(Cart $cart): Cart
    {
        return Cart::query()->where('tenant_id', $cart->tenant_id)->where('user_id', $cart->user_id)
            ->lockForUpdate()->findOrFail($cart->id);
    }

    public function activeForUpdate(int $tenantId, int $userId): ?Cart
    {
        return Cart::active()->where('tenant_id', $tenantId)->where('user_id', $userId)->lockForUpdate()->first();
    }

    public function createBasket(int $tenantId, int $userId, int $currencyId, DateTimeInterface $expiresAt): Cart
    {
        return Cart::create([
            'tenant_id' => $tenantId, 'user_id' => $userId, 'currency_id' => $currencyId,
            'coupon_discount' => 0, 'subtotal' => 0, 'discount_total' => 0, 'tax_total' => 0,
            'shipping_total' => 0, 'grand_total' => 0, 'expires_at' => $expiresAt,
        ]);
    }

    public function setCycle(Cart $cart, string $cycle, ?int $version = null): void
    {
        $cart->forceFill(['purchase_cycle' => $cycle] + ($version === null ? [] : ['basket_version' => $version]))->save();
    }

    public function clearBasket(Cart $cart, string $cycle, DateTimeInterface $expiresAt): void
    {
        $cart->forceFill([
            'purchase_cycle' => $cycle, 'basket_version' => 1, 'subtotal' => 0, 'discount_total' => 0,
            'tax_total' => 0, 'shipping_total' => 0, 'grand_total' => 0,
            'coupon_id' => null, 'coupon_code' => null, 'coupon_discount' => 0, 'expires_at' => $expiresAt,
        ])->save();
    }

    public function refreshBasket(Cart $cart): Cart
    {
        $withItems = $cart->relationLoaded('items');
        $cart->unsetRelation('items')->refresh();

        return $withItems ? $this->loadBasket($cart) : $cart;
    }

    public function saveQuote(Cart $cart, array $totals, DateTimeInterface $expiresAt): Cart
    {
        $cart->forceFill([
            ...array_intersect_key($totals, array_flip([
                'subtotal', 'discount_total', 'coupon_discount', 'shipping_total', 'tax_total', 'grand_total',
            ])),
            'expires_at' => $expiresAt,
        ])->save();

        return $this->refreshBasket($cart);
    }

    public function cartForLine(CartItem $item): ?Cart
    {
        return $item->cart()->where('tenant_id', $item->tenant_id)->first();
    }

    public function loadBasket(Cart $cart): Cart
    {
        return $cart->load([
            'currency',
            'items' => fn ($query) => $query->where('tenant_id', $cart->tenant_id)
                ->withTenantCatalog((int) $cart->tenant_id, true)->orderBy('created_at', 'desc'),
        ])->loadCount(['items' => fn ($query) => $query->where('tenant_id', $cart->tenant_id)]);
    }

    public function loadPricingContext(Cart $cart): void
    {
        $cart->loadMissing(['currency', 'user']);
    }

    public function couponCategories(int $tenantId, array $productIds): Collection
    {
        return DB::table('product_category as pc')
            ->join('products as p', 'p.id', '=', 'pc.product_id')
            ->join('categories as c', 'c.id', '=', 'pc.category_id')
            ->where('p.tenant_id', $tenantId)->where('c.tenant_id', $tenantId)
            ->whereIn('pc.product_id', $productIds)
            ->get(['pc.product_id', 'pc.category_id'])->groupBy('product_id');
    }

    protected function fileFields(): array
    {
        return [];
    }
}
