<?php

declare(strict_types=1);

namespace Modules\Seo\App\Services;

use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\Brand\App\Models\Brand;
use Modules\Category\App\Models\Category;
use Modules\Cms\App\Models\CmsPage;
use Modules\Cms\App\Support\CmsPageSlug;
use Modules\Product\App\Models\Product;
use Modules\Seo\App\Contracts\SitemapGeneratorServiceInterface;
use Modules\Seo\App\Enums\SeoEntityType;
use Modules\Seo\App\Models\SeoMetaOverride;
use Modules\Seo\App\Repositories\SeoMetaOverrideRepository;
use Modules\Seo\App\Support\ProductIndexability;
use Modules\Seo\App\Support\SitemapArtifacts;
use Modules\Seo\App\Support\StorefrontSeoUrls;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantSetting;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use RuntimeException;

final readonly class SitemapGeneratorService implements SitemapGeneratorServiceInterface
{
    private const ENTRIES_PER_FILE = 5000;

    public function __construct(
        private SeoMetaOverrideRepository $metaRepository,
        private SitemapArtifacts $artifacts,
        private StorefrontSeoUrls $urls,
        private ProductIndexability $productIndexability,
    ) {}

    public function generateSitemap(int $tenantId): string
    {
        $code = $this->tenantCode($tenantId);
        $origin = $this->urls->origin($tenantId, $code);
        if ($code === null || $origin === null) {
            throw new RuntimeException('The tenant has no sitemap origin.');
        }

        $version = $this->artifacts->newVersion();
        $published = [];
        $outOfStock = $this->productIndexability->outOfStockProductIds($tenantId);
        $sources = [
            'products' => $this->entries(
                Product::where('products.tenant_id', $tenantId)
                    ->published()
                    ->whereDoesntHave('vendor', fn (Builder $vendor) => $vendor->whereHas('tenantVendors', fn (Builder $link) =>
                        $link->where('tenant_id', $tenantId)->where('status', TenantVendorStatus::SUSPENDED->value)))
                    ->when($outOfStock !== [], fn (Builder $query) => $query->whereIntegerNotInRaw('products.id', $outOfStock))
                    ->select(['products.id', 'products.slug', 'products.updated_at'])->with('translations'),
                SeoEntityType::PRODUCT, $tenantId, $origin,
            ),
            'categories' => $this->entries(Category::where('tenant_id', $tenantId)->active(), SeoEntityType::CATEGORY, $tenantId, $origin),
            'pages' => $this->entries(CmsPage::where('tenant_id', $tenantId)->published()->with('translations'), SeoEntityType::PAGE, $tenantId, $origin),
            'brands' => $this->entries(Brand::where('tenant_id', $tenantId)->active(), SeoEntityType::BRAND, $tenantId, $origin),
        ];

        foreach ($sources as $type => $entries) {
            $chunk = [];
            $page = 1;
            foreach ($entries as $entry) {
                $chunk[] = $entry;
                if (count($chunk) === self::ENTRIES_PER_FILE) {
                    $published[] = $this->writeChunk($code, $version, $type, $page++, $chunk);
                    $chunk = [];
                }
            }
            if ($chunk !== [] || $page === 1) {
                $published[] = $this->writeChunk($code, $version, $type, $page, $chunk);
            }
        }

        $this->artifacts->write($code, $version, 'sitemap.xml', $this->renderIndex($origin, $published, $version));
        $this->artifacts->publish($code, $version);
        rescue(fn () => $this->artifacts->prune($code, $version));

        return $this->indexPath($tenantId);
    }

    private function writeChunk(string $code, string $version, string $type, int $page, array $entries): string
    {
        $name = 'sitemap-'.$type.($page > 1 ? '-'.$page : '').'.xml';
        $this->artifacts->write($code, $version, $name, $this->renderUrlSet($entries));

        return $name;
    }

    private function entries(Builder $query, SeoEntityType $type, int $tenantId, string $origin): Generator
    {
        $overrides = $this->metaRepository->overridesForType($tenantId, $type);
        if ($type === SeoEntityType::PAGE) {
            yield from $this->localizedEntries(StorefrontSeoUrls::localizedPaths('/'), $origin, null);
            yield from $this->localizedEntries(StorefrontSeoUrls::localizedPaths('/shop'), $origin, null);
        }

        foreach ($query->lazyById(500, $query->getModel()->qualifyColumn('id'), 'id') as $entity) {
            $paths = match ($type) {
                SeoEntityType::PRODUCT => StorefrontSeoUrls::productPaths($entity),
                SeoEntityType::PAGE => CmsPageSlug::localizedPaths($entity->translatedFields()),
                SeoEntityType::CATEGORY => StorefrontSeoUrls::localizedPaths('/shop', ['categoryId' => $entity->id]),
                SeoEntityType::BRAND => StorefrontSeoUrls::localizedPaths('/shop', ['brandId' => $entity->id]),
            };
            if ($type === SeoEntityType::PAGE && $paths === [] && CmsPageSlug::valid((string) $entity->slug)) {
                $paths = ['en' => CmsPageSlug::path((string) $entity->slug, 'en')];
            }
            $lastModified = $type === SeoEntityType::PAGE
                ? ($entity->live_updated_at ?? $entity->updated_at) : $entity->updated_at;
            yield from $this->localizedEntries($paths, $origin, $lastModified?->toAtomString(), $overrides->get($entity->id));
        }
    }

    private function localizedEntries(array $paths, string $origin, ?string $lastModified, ?Collection $overrides = null): Generator
    {
        $indexed = [];
        $shared = $overrides?->get(SeoMetaOverride::SHARED_LOCALE);
        foreach ($paths as $locale => $path) {
            $override = $overrides?->get($locale);
            $location = $origin.$path;
            $canonical = StorefrontSeoUrls::canonical($override?->canonical_url, $origin)
                ?? StorefrontSeoUrls::canonical($shared?->canonical_url, $origin)
                ?? $location;
            // The storefront only uses dashboard redirects for missing routes.
            // A published, canonical route retains its content and stays listed.
            if (($override?->noindex ?? $shared?->noindex ?? false) || $canonical !== $location) {
                continue;
            }

            $indexed[$locale] = $location;
        }

        foreach ($indexed as $location) {
            yield ['loc' => $location, 'lastmod' => $lastModified, 'alternates' => $indexed];
        }
    }

    public function getRobotsContent(int $tenantId): string
    {
        $custom = TenantSetting::where('tenant_id', $tenantId)->value('seo_robots_custom');
        $content = is_string($custom) && trim($custom) !== '' ? rtrim($custom) : "User-agent: *\nAllow: /";
        $sitemapUrl = $this->status($tenantId, includeTimestamp: false)['sitemap_url'];
        $directive = 'Sitemap: '.$sitemapUrl;

        if ($sitemapUrl && ! preg_match('/^Sitemap:\s*'.preg_quote($sitemapUrl, '/').'\s*$/im', $content)) {
            $content .= "\n\n".$directive;
        }

        return $content."\n";
    }

    public function status(int $tenantId, bool $includeTimestamp = true): array
    {
        $code = $this->tenantCode($tenantId);
        $origin = $this->urls->origin($tenantId, $code);
        $current = $includeTimestamp && $code !== null ? $this->artifacts->current($code) : [];

        return [
            'last_generated_at' => $current['generated_at'] ?? null,
            'sitemap_url' => $origin === null ? null : $origin.'/sitemap.xml',
        ];
    }

    public function read(int $tenantId, ?string $type = null, ?string $version = null): ?string
    {
        $code = $this->tenantCode($tenantId);
        if ($code === null || ($version !== null && preg_match('/^'.SitemapArtifacts::VERSION_PATTERN.'$/D', $version) !== 1)) {
            return null;
        }

        return $this->artifacts->read($code, $type === null ? 'sitemap.xml' : 'sitemap-'.$type.'.xml', $version);
    }

    public function indexPath(int $tenantId): string
    {
        return $this->artifacts->path($this->tenantCode($tenantId) ?? (string) $tenantId, 'sitemap.xml');
    }

    public function subPath(int $tenantId, string $typeSlug): string
    {
        return $this->artifacts->path($this->tenantCode($tenantId) ?? (string) $tenantId, 'sitemap-'.$typeSlug.'.xml');
    }

    private function tenantCode(int $tenantId): ?string
    {
        return Tenant::withoutActiveScope()->whereKey($tenantId)->value('code');
    }

    private function renderUrlSet(array $entries): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">'."\n";
        foreach ($entries as $entry) {
            $xml .= '  <url><loc>'.$this->escape($entry['loc']).'</loc>';
            if ($entry['lastmod'] !== null) {
                $xml .= '<lastmod>'.$this->escape($entry['lastmod']).'</lastmod>';
            }
            if (count($entry['alternates']) > 1) {
                foreach ($entry['alternates'] as $locale => $location) {
                    $xml .= '<xhtml:link rel="alternate" hreflang="'.$locale.'" href="'.$this->escape($location).'"/>';
                }
            }
            $xml .= "</url>\n";
        }

        return $xml."</urlset>\n";
    }

    private function renderIndex(string $origin, array $names, string $version): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        $lastModified = gmdate('Y-m-d\TH:i:s\Z');
        foreach ($names as $name) {
            $xml .= '  <sitemap><loc>'.$this->escape($origin.'/'.$name.'?v='.$version).'</loc><lastmod>'.$lastModified."</lastmod></sitemap>\n";
        }

        return $xml."</sitemapindex>\n";
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
