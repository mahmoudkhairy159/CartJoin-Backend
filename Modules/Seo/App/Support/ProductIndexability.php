<?php

declare(strict_types=1);

namespace Modules\Seo\App\Support;

use Modules\Inventory\App\Models\InventoryBalance;
use Modules\Tenant\App\Models\TenantSetting;

final class ProductIndexability
{
    public function hidesOutOfStock(int $tenantId): bool
    {
        return (bool) TenantSetting::where('tenant_id', $tenantId)->value('seo_noindex_out_of_stock');
    }

    public function outOfStockProductIds(int $tenantId): array
    {
        if (! $this->hidesOutOfStock($tenantId)) {
            return [];
        }

        return InventoryBalance::query()->atCheckoutLocation()
            ->join('product_variants as seo_variant', function ($join): void {
                $join->on('inventory_balances.variant_id', '=', 'seo_variant.id')
                    ->on('inventory_balances.tenant_id', '=', 'seo_variant.tenant_id');
            })
            ->where('inventory_balances.tenant_id', $tenantId)
            ->where('seo_variant.is_active', 1)
            ->where('seo_variant.price', '>', 0)
            ->groupBy('seo_variant.product_id')
            ->havingRaw('MAX(inventory_balances.on_hand - inventory_balances.reserved) <= 0')
            ->pluck('seo_variant.product_id')
            ->all();
    }
}
