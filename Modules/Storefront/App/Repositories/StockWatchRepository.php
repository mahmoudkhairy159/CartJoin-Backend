<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\Inventory\App\Models\InventoryBalance;
use Modules\Product\App\Models\ProductVariant;
use Modules\Storefront\App\Models\StockWatch;

final class StockWatchRepository
{
    public function forTenant(int $tenantId): Builder
    {
        return StockWatch::query()->where('tenant_id', $tenantId);
    }

    public function variant(int $tenantId, int $variantId): ?ProductVariant
    {
        return ProductVariant::query()->where('tenant_id', $tenantId)->where('is_active', 1)
            ->where('price', '>', 0)->whereHas('product', fn ($p) => $p->published())
            ->with('product.translations')->find($variantId);
    }

    public function balances(int $tenantId): Builder
    {
        return InventoryBalance::query()->atCheckoutLocation()->where('tenant_id', $tenantId);
    }
}
