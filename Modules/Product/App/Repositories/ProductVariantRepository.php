<?php

declare(strict_types=1);

namespace Modules\Product\App\Repositories;

use Illuminate\Support\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Product\App\Models\ProductVariant;

class ProductVariantRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return ProductVariant::class;
    }

    /**
     * All variants belonging to a product (tenant scoping is handled upstream
     * by requireTenantOwnership() / dual-scoping in the controllers).
     *
     * @return Collection<int, ProductVariant>
     */
    public function getForProduct(int $productId): Collection
    {
        return $this->model
            ->where('product_id', $productId)
            ->with(['attributeValues.attribute', 'image'])
            ->orderBy('sort_order', 'asc')
            ->get();
    }

    /**
     * Build the cartesian product of the supplied attribute-value matrix.
     * Each row is an array of AttributeValue ids defining one variant.
     *
     * @param  array<int, int[]>  $matrix  e.g. ['size' => [1,2], 'color' => [10,11]]
     * @return array<int, int[]>
     */
    public function cartesianProduct(array $matrix): array
    {
        $sets = array_values($matrix);
        if (empty($sets)) {
            return [];
        }

        $result = [[]];
        foreach ($sets as $set) {
            $next = [];
            foreach ($result as $partial) {
                foreach ($set as $valueId) {
                    $next[] = array_merge($partial, [$valueId]);
                }
            }
            $result = $next;
        }

        return $result;
    }

    /**
     * True if the given SKU is already used within the tenant.
     */
    public function skuExistsInTenant(string $sku, int $tenantId, ?int $ignoreId = null): bool
    {
        return $this->model
            ->where('tenant_id', $tenantId)
            ->where('sku', $sku)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();
    }
}
