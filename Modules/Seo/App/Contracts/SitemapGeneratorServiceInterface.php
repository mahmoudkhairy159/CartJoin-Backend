<?php

declare(strict_types=1);

namespace Modules\Seo\App\Contracts;

interface SitemapGeneratorServiceInterface
{
    /**
     * Generate (or regenerate) this tenant's sitemap index + sub-sitemaps and
     * write them to `storage/app/sitemaps/{tenant.code}/` (REQ-072-002).
     *
     * Collects published Products (excluding vendor-suspended-on-this-tenant
     * and any `noindex`-flagged entity), active Categories/Brands, and
     * published CmsPages. Returns the absolute path of the written index.
     */
    public function generateSitemap(int $tenantId): string;

    /**
     * The robots.txt content for this tenant: the custom override from
     * `tenant_settings.seo_robots_custom` when set, otherwise a sensible
     * default that points crawlers at the sitemap index.
     */
    public function getRobotsContent(int $tenantId): string;

    /**
     * Absolute path to a tenant's sitemap index file, whether or not it has
     * been generated yet. The public controller uses this to locate/serve the
     * file (and to 404 when it does not yet exist).
     */
    public function indexPath(int $tenantId): string;

    /**
     * Absolute path to a tenant's sub-sitemap file for a given type slug
     * (`products`, `categories`, `pages`, `brands`).
     */
    public function subPath(int $tenantId, string $typeSlug): string;
}
