<?php

declare(strict_types=1);

namespace Modules\Product\App\Contracts;

use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\Product\App\Models\Product;

interface ProductRepositoryInterface extends CrudRepositoryInterface
{
    public function requireTenantProduct(int $tenantId, int $productId): Product;

    public function requireVendorProduct(int $tenantId, int $vendorId, int $productId, array $with = []): Product;

    public function publishedBySlug(int $tenantId, string $slug): Product;

    public function skuExistsInTenant(string $sku, int $tenantId, ?int $ignoreId = null): bool;

    public function uniqueSlugForTenant(string $slug, int $tenantId, ?int $ignoreId = null): string;

    public function hasPublishedSlug(int $tenantId, string $slug): bool;

    public function existsForRedirectTarget(int $tenantId, int $productId): bool;

    public function existsForTenant(int $tenantId, int $productId): bool;

    public function findRedirectTarget(int $tenantId, int $productId, bool $published): ?Product;

    public function isPublishedProduct(int $tenantId, int $productId): bool;

    public function storedSlugs(Product $product): array;

    public function recordFormerSlugs(Product $product, array $slugs): void;

    public function findPublishedSlugHistory(int $tenantId, string $slug): ?array;

    public function lockActiveVendorProducts(Product $product, int $limit): int;
}
