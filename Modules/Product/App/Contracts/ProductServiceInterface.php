<?php

declare(strict_types=1);

namespace Modules\Product\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\Currency\App\Support\CatalogCurrency;
use Modules\Product\App\Models\Product;

interface ProductServiceInterface extends BaseServiceInterface
{
    public function requireTenantProduct(int $tenantId, int $productId): Product;

    /** @param list<string> $with */
    public function requireVendorProduct(int $tenantId, int $vendorId, int $productId, array $with = []): Product;

    public function publishedPage(int $tenantId, array $filters, CatalogCurrency $currency, int $perPage): LengthAwarePaginator;

    /** @return Collection<int, Product> */
    public function publishedHighlights(int $tenantId, ?int $categoryId, int $limit): Collection;

    public function publishedBySlug(int $tenantId, string $slug): Product;
}
