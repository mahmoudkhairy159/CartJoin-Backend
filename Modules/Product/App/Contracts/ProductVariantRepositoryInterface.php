<?php

declare(strict_types=1);

namespace Modules\Product\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\Product\App\Models\ProductVariant;

interface ProductVariantRepositoryInterface extends CrudRepositoryInterface
{
    public function forResponse(int $productId, array $ids): Collection;

    public function requireForProduct(int $productId, int $variantId): ProductVariant;

    public function getForProduct(int $productId, int $perPage, int $page = 1): LengthAwarePaginator;

    public function cartesianProduct(array $matrix): array;

    public function skuExistsInTenant(string $sku, int $tenantId, ?int $ignoreId = null): bool;

    public function updateVariant(ProductVariant $record, array $changes): void;
}
