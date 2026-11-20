<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Repositories;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Inventory\App\Contracts\InventoryVariantRepositoryInterface;
use Modules\Inventory\App\Filters\InventoryVariantFilter;
use Modules\Product\App\Models\ProductVariant;

class InventoryVariantRepository extends CustomBaseRepository implements InventoryVariantRepositoryInterface
{
    public function model(): string
    {
        return ProductVariant::class;
    }

    public function listForVendor(int $vendorId, int $tenantId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        // Start from the catalog so variants without a balance are included.
        return $this->model->newQuery()
            ->where('product_variants.tenant_id', $tenantId)
            ->whereHas('product', fn (Builder $query) => $query
                ->where('products.tenant_id', $tenantId)
                ->where('products.vendor_id', $vendorId))
            ->filter(Arr::only($filters, ['search']), InventoryVariantFilter::class)
            ->with(['translations', 'product.translations', 'attributeValues.translations'])
            ->orderBy('product_variants.id')
            ->paginate(ApiPagination::limit($perPage));
    }
}
