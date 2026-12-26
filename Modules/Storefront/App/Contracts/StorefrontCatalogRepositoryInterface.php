<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Contracts;

use Illuminate\Support\Collection;
use Modules\Product\App\Models\Product;

interface StorefrontCatalogRepositoryInterface
{
    public function facetData(int $tenantId, array $filters): array;

    public function hasPublishedProduct(string $slug, int $tenantId): bool;

    public function detail(int $tenantId, string $slug): ?Product;

    public function checkoutBalances(int $tenantId, array $variantIds): Collection;
}
