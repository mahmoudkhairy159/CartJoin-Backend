<?php

declare(strict_types=1);

namespace Modules\Product\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Product\App\Contracts\ProductVariantRepositoryInterface;
use Modules\Product\App\Models\ProductVariant;

class ProductVariantRepository extends CustomBaseRepository implements ProductVariantRepositoryInterface
{
    private const RESOURCE_RELATIONS = ['translations', 'attributeValues.translations', 'attributeValues.attribute.translations', 'image'];

    /** @param list<int> $ids */
    public function forResponse(int $productId, array $ids): Collection
    {
        return $this->applyTenantPredicate($this->model->newQuery())
            ->where('product_id', $productId)
            ->whereKey($ids)
            ->with(self::RESOURCE_RELATIONS)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    public function model(): string
    {
        return ProductVariant::class;
    }

    public function requireForProduct(int $productId, int $variantId): ProductVariant
    {
        return $this->applyTenantPredicate($this->model->newQuery())
            ->where('product_id', $productId)
            ->findOrFail($variantId);
    }

    public function getForProduct(int $productId, int $perPage, int $page = 1): LengthAwarePaginator
    {
        return $this->applyTenantPredicate($this->model->newQuery())
            ->where('product_id', $productId)
            ->with(self::RESOURCE_RELATIONS)
            ->orderBy('sort_order', 'asc')
            ->orderBy('id')
            ->paginate($perPage, ['*'], 'page', $page);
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

    public function updateVariant(ProductVariant $record, array $changes): void
    {
        $this->updateStoredModel($record, $changes);
    }
}
