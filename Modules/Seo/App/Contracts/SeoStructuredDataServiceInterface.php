<?php

declare(strict_types=1);

namespace Modules\Seo\App\Contracts;

use Modules\Brand\App\Models\Brand;
use Modules\Category\App\Models\Category;
use Modules\Product\App\Models\Product;

interface SeoStructuredDataServiceInterface
{
    /**
     * schema.org `Product` JSON-LD for a product (REQ-072-005).
     *
     * `offers.price` is sourced from the product's minimum active variant
     * (`product_variants` where `is_active = 1` and `price > 0`), as a
     * decimal:2 string. Omitted entirely when the product has no salable
     * variant.
     *
     * @return array<string, mixed>
     */
    public function forProductJsonLd(Product $product, array $availableByVariant = [], ?string $locale = null): array;

    /**
     * schema.org `CollectionPage` / `BreadcrumbList` JSON-LD for a category.
     *
     * @return array<string, mixed>
     */
    public function forCategoryJsonLd(Category $category): array;

    /**
     * schema.org `Brand` JSON-LD.
     *
     * @return array<string, mixed>
     */
    public function forBrandJsonLd(Brand $brand): array;

    /**
     * schema.org `BreadcrumbList` JSON-LD from a breadcrumb trail.
     *
     * @param  list<array{name:string, url:?string}>  $breadcrumbs
     * @return array<string, mixed>
     */
    public function forBreadcrumbJsonLd(array $breadcrumbs): array;
}
