<?php

declare(strict_types=1);

namespace Modules\Cart\App\Repositories;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Cart\App\Models\Cart;
use Modules\Order\App\Models\Order;

class CartRepository extends CustomBaseRepository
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
            ->where('tenant_id', $tenantId)->with('variant.product')])->first();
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

    protected function fileFields(): array
    {
        return [];
    }
}
