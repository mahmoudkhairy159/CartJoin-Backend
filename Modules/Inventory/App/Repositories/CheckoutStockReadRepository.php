<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Inventory\App\Contracts\CheckoutStockReadRepositoryInterface;
use Modules\Inventory\App\Models\InventoryBalance;

final class CheckoutStockReadRepository extends CustomBaseRepository implements CheckoutStockReadRepositoryInterface
{
    public function model(): string
    {
        return InventoryBalance::class;
    }

    public function available(int $tenantId, int $variantId, int $quantity): bool
    {
        // Availability follows the same checkout location ordering without creating a location.
        return $this->model->newQuery()->where('inventory_balances.tenant_id', $tenantId)
            ->where('variant_id', $variantId)->atCheckoutLocation()
            ->whereHas('variant', fn (Builder $variant) => $variant->where('product_variants.tenant_id', $tenantId)
                ->whereHas('product', fn (Builder $product) => $product->where('products.tenant_id', $tenantId)))
            ->where('on_hand', '>=', 0)->where('reserved', '>=', 0)
            ->whereRaw('(on_hand - reserved) >= ?', [$quantity])->exists();
    }
}
