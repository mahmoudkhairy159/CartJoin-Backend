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

    public function forTenant(int $tenantId): Builder
    {
        return StockWatch::query()->where('tenant_id', $tenantId);
    }

    public function variant(int $tenantId, int $variantId): ?ProductVariant
    {
        return ProductVariant::query()->where('tenant_id', $tenantId)->where('is_active', 1)
            ->where('price', '>', 0)->whereHas('product', fn ($p) => $p->where('products.tenant_id', $tenantId)->published())
            ->with('product.translations')->find($variantId);
    }

    public function balances(int $tenantId): Builder
    {
        return InventoryBalance::query()->atCheckoutLocation()->where('tenant_id', $tenantId);
    }
}
