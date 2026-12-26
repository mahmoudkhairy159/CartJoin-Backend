<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Contracts;

/**
 * Public composition / BFF layer (REQ-073-002 / 004 / 005 / 006).
 *
 * Aggregates already-real Product, CMS, Banner, Seo, Review,
 * RecommendationEngine, and Inventory data into single, tenant-resolved,
 * cached responses. Every method takes an explicit `$tenantId` resolved from
 * context by the caller; `tenant_id` never appears in any returned payload
 * (Constitution Principle I).
 */
interface StorefrontCompositionServiceInterface
{
    /**
     * Composed home page: banners + home_config sections + CMS content blocks.
     *
     * @return array<string, mixed>
     */
    public function home(int $tenantId, string $locale, int $currencyId): array;

    public function previewHomeLayout(int $tenantId, string $locale, array $homeConfig): array;

    /**
     * Composed product detail: product/variants/stock + rating summary +
     * related items + SEO meta/JSON-LD + side banners.
     *
     * @return array<string, mixed>
     */
    public function productDetail(string $slug, int $tenantId, string $locale, int $currencyId): array;

    public function hasPublishedProduct(string $slug, int $tenantId): bool;

    /**
     * Composed, filterable product listing (reuses Product's own filter).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function facets(int $tenantId, array $filters, int $currencyId = 0): array;

    public function productListing(array $filters, int $tenantId, string $locale, int $currencyId, int $perPage = 12, ?int $shoppingJourneyId = null): array;

    /**
     * Flush every cached composed page for one tenant (called by the
     * vendor-suspension listener). Scoped to the one affected tenant.
     */
    public function flushForTenant(int $tenantId): void;
}
