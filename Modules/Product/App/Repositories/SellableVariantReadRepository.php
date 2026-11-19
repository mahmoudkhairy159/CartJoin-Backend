<?php

declare(strict_types=1);

namespace Modules\Product\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Product\App\Contracts\SellableVariantReadInterface;
use Modules\Product\App\Models\ProductVariant;

final class SellableVariantReadRepository extends CustomBaseRepository implements SellableVariantReadInterface
{
    public function model(): string
    {
        return ProductVariant::class;
    }

    public function isSellable(int $tenantId, int $variantId): bool
    {
        return $this->sellableVariants($tenantId)->whereKey($variantId)->exists();
    }

    public function sellableVendors(int $tenantId, array $variantIds, bool $requirePositiveBasePrice = true): array
    {
        if ($variantIds === []) {
            return [];
        }

        return $this->sellableVariants($tenantId, $requirePositiveBasePrice)->whereKey($variantIds)
            ->with('product:id,vendor_id')->get(['id', 'product_id'])
            ->mapWithKeys(static fn (ProductVariant $variant): array => [
                (int) $variant->id => $variant->product?->vendor_id === null ? null : (int) $variant->product->vendor_id,
            ])->all();
    }

    private function sellableVariants(int $tenantId, bool $requirePositiveBasePrice = true): Builder
    {
        return $this->model->newQuery()->where('tenant_id', $tenantId)
            ->when($requirePositiveBasePrice,
                fn (Builder $query) => $query->matchingShopOptions([]),
                fn (Builder $query) => $query->where('is_active', 1))
            ->whereHas('product', fn (Builder $product) => $product->where('products.tenant_id', $tenantId)->published());
    }
}
