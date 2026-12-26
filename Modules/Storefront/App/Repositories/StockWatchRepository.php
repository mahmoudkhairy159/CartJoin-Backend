<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\Inventory\App\Models\InventoryBalance;
use Modules\Product\App\Models\ProductVariant;
use Modules\Storefront\App\Contracts\StockWatchRepositoryInterface;
use Modules\Storefront\App\Models\StockWatch;
use Modules\User\App\Models\User;

final class StockWatchRepository implements StockWatchRepositoryInterface
{
    public function activeBuyer(int $tenantId, int $userId): ?User
    {
        return User::query()->where('is_guest', 0)->where('blocked', 0)->where('is_active', 1)
            ->whereHas('tenantCustomers', fn (Builder $links) => $links->where('tenant_customers.tenant_id', $tenantId)
                ->where('tenant_customers.is_active', 1)->where('tenant_customers.blocked', 0))
            ->find($userId);
    }

    private function forTenant(int $tenantId): Builder
    {
        return StockWatch::query()->where('tenant_id', $tenantId);
    }

    public function variant(int $tenantId, int $variantId): ?ProductVariant
    {
        return ProductVariant::query()->where('tenant_id', $tenantId)->where('is_active', 1)
            ->where('price', '>', 0)->whereHas('product', fn ($p) => $p->where('products.tenant_id', $tenantId)->published())
            ->with('product.translations')->find($variantId);
    }

    private function balances(int $tenantId): Builder
    {
        return InventoryBalance::query()->atCheckoutLocation()->where('tenant_id', $tenantId);
    }

    public function watching(int $tenantId, int $userId, int $variantId): bool
    {
        return $this->forTenant($tenantId)->where('user_id', $userId)->where('variant_id', $variantId)->exists();
    }

    public function subscribe(int $tenantId, int $userId, int $variantId): void
    {
        $watch = $this->forTenant($tenantId)->firstOrCreate([
            'tenant_id' => $tenantId, 'user_id' => $userId, 'variant_id' => $variantId,
        ]);
        if (! $watch->exists) {
            throw new \RuntimeException('StockWatch creation was rejected.');
        }
    }

    public function unsubscribe(int $tenantId, int $userId, int $variantId): void
    {
        $this->forTenant($tenantId)->where('user_id', $userId)->where('variant_id', $variantId)->delete();
    }

    public function availableQuantity(int $tenantId, int $variantId): ?int
    {
        return $this->balances($tenantId)->where('variant_id', $variantId)->first()?->available;
    }

    public function readyWatchIds(int $tenantId): iterable
    {
        $ready = $this->balances($tenantId)->whereColumn('on_hand', '>', 'reserved')->select('variant_id');

        return $this->forTenant($tenantId)->whereIn('variant_id', $ready)->select('id')->lazyById(100)->pluck('id');
    }

    public function lockWatch(int $tenantId, int $watchId): ?StockWatch
    {
        return $this->forTenant($tenantId)->lockForUpdate()->find($watchId);
    }

    public function consume(StockWatch $watch): void
    {
        if (! $watch->delete()) {
            throw new \RuntimeException('StockWatch deletion was rejected.');
        }
    }
}
