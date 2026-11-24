<?php

declare(strict_types=1);

namespace Modules\Seo\App\Contracts;

interface SitemapGeneratorServiceInterface
{
    /**
     * Publish a complete version of a tenant's XML index and shards to the
     * configured disk. Returns the disk path of the index.
     */
    public function generateSitemap(int $tenantId): string;

    /**
     * Render custom or default crawl rules with the primary sitemap URL.
     */
    public function getRobotsContent(int $tenantId): string;

    /** Disk path to the current index, with legacy fallback. */
    public function indexPath(int $tenantId): string;

    /** Disk path to the current shard, with legacy fallback. */
    public function subPath(int $tenantId, string $typeSlug): string;

    public function read(int $tenantId, ?string $type = null, ?string $version = null): ?string;

    public function status(int $tenantId): array;
}
