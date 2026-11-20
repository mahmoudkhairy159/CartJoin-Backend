<?php

declare(strict_types=1);

namespace Modules\Seo\App\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Modules\Brand\App\Models\Brand;
use Modules\Category\App\Models\Category;
use Modules\Cms\App\Models\CmsPage;
use Modules\Cms\App\Support\CmsPageSlug;
use Modules\Product\App\Models\Product;
use Modules\Seo\App\Contracts\SitemapGeneratorServiceInterface;
use Modules\Seo\App\Enums\SeoEntityType;
use Modules\Seo\App\Repositories\SeoMetaOverrideRepository;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantSetting;
use Modules\Vendor\App\Enums\TenantVendorStatus;

/**
 * Builds a tenant's sitemap index + sub-sitemaps and writes them to disk
 * (REQ-072-002).
 *
 * Collection rules (each enforced here so the nightly job and the manual
 * "regenerate" endpoint share one source of truth):
 *   - Products: `scopePublished()` AND not vendor-suspended on this tenant
 *     (`tenant_vendors.status = SUSPENDED` for the product's vendor + this
 *     tenant) AND not `noindex`-overridden.
 *   - Categories / Brands: active (their own `HasActiveScope`) AND not
 *     `noindex`-overridden.
 *   - Pages: `scopePublished()` AND not `noindex`-overridden.
 *
 * Files are written to `storage/app/sitemaps/{tenant.code}/`. The directory
 * key is `tenant.code` (stable, non-translated) — see research.md R8.
 *
 * The service writes plain XML (no sitemap package). Entries carry a
 * best-effort absolute URL built from the tenant code subdomain against the
 * configured storefront base; the storefront layer (073) owns the real
 * routing/base domain.
 */
class SitemapGeneratorService implements SitemapGeneratorServiceInterface
{
    public function __construct(
        protected readonly SeoMetaOverrideRepository $metaRepository,
    ) {}

    /**
     * Build the entries for one entity type, excluding noindex overrides.
     *
     * @return list<array{loc:string,lastmod:?string}>
     */
    public function generateSitemap(int $tenantId): string
    {
        $tenant = Tenant::withoutActiveScope()->find($tenantId);

        // No tenant → nothing to generate (the public route will 404).
        if ($tenant === null) {
            return $this->indexPath($tenantId);
        }

        $baseUrl = $this->tenantBaseUrl($tenant);
        $dir = $this->directory((string) $tenant->code);
        Storage::disk('local')->makeDirectory($dir);

        $subSitemaps = [
            'products' => $this->productEntries($tenantId, $baseUrl),
            'categories' => $this->categoryEntries($tenantId, $baseUrl),
            'pages' => $this->pageEntries($tenantId, $baseUrl),
            'brands' => $this->brandEntries($tenantId, $baseUrl),
        ];

        foreach ($subSitemaps as $type => $entries) {
            Storage::disk('local')->put(
                "{$dir}/sitemap-{$type}.xml",
                $this->renderUrlSet($entries),
            );
        }

        $index = $this->renderIndex($baseUrl, array_keys($subSitemaps));
        Storage::disk('local')->put("{$dir}/sitemap.xml", $index);

        return $this->indexPath($tenantId);
    }

    public function getRobotsContent(int $tenantId): string
    {
        $custom = TenantSetting::where('tenant_id', $tenantId)->value('seo_robots_custom');

        if (is_string($custom) && trim($custom) !== '') {
            return $custom;
        }

        // Default: allow all, point at the sitemap index.
        $tenant = Tenant::withoutActiveScope()->find($tenantId);
        $sitemapUrl = $tenant !== null
            ? $this->tenantBaseUrl($tenant).'/sitemap.xml'
            : config('app.url').'/sitemap.xml';

        return "User-agent: *\nAllow: /\n\nSitemap: {$sitemapUrl}\n";
    }

    public function indexPath(int $tenantId): string
    {
        return $this->absolutePath($tenantId, 'sitemap.xml');
    }

    public function subPath(int $tenantId, string $typeSlug): string
    {
        return $this->absolutePath($tenantId, "sitemap-{$typeSlug}.xml");
    }

    /**
     * Resolve a generated file through the same disk that wrote it.
     *
     * Both paths used to be built as storage_path('app/...'), while
     * generateSitemap() writes through Storage::disk('local') — whose root is
     * storage/app/private. The controller's file_exists() check therefore
     * looked one directory above the file and answered 404 for every sitemap
     * that had just been generated.
     */
    protected function absolutePath(int $tenantId, string $filename): string
    {
        $tenant = Tenant::withoutActiveScope()->find($tenantId);
        $code = $tenant !== null ? (string) $tenant->code : (string) $tenantId;

        return Storage::disk('local')->path("{$this->directory($code)}/{$filename}");
    }

    // ------------------------------------------------------------------
    // Entity collectors
    // ------------------------------------------------------------------

    /**
     * @return list<array{loc:string,lastmod:?string}>
     */
    protected function productEntries(int $tenantId, string $baseUrl): array
    {
        $noindex = $this->noindexIds($tenantId, SeoEntityType::PRODUCT);

        $products = Product::where('tenant_id', $tenantId)
            ->published()
            ->whereDoesntHave('vendor', function (Builder $vendorQuery) use ($tenantId): void {
                // Exclude products whose vendor is SUSPENDED on THIS tenant.
                $vendorQuery->whereHas('tenantVendors', function (Builder $pivot) use ($tenantId): void {
                    $pivot->where('tenant_id', $tenantId)
                        ->where('status', TenantVendorStatus::SUSPENDED->value);
                });
            })
            ->when($noindex !== [], fn ($q) => $q->whereNotIn('id', $noindex))
            ->with('translations')->select(['id', 'slug', 'updated_at'])
            ->get();

        return $products->filter(fn ($p) => filled($p->slug))->map(fn ($p) => [
            'loc' => rtrim($baseUrl, '/').'/product/'.rawurlencode((string) $p->slug),
            'lastmod' => $p->updated_at?->toAtomString(),
        ])->all();
    }

    /**
     * @return list<array{loc:string,lastmod:?string}>
     */
    protected function categoryEntries(int $tenantId, string $baseUrl): array
    {
        $noindex = $this->noindexIds($tenantId, SeoEntityType::CATEGORY);

        $categories = Category::where('tenant_id', $tenantId)
            ->when($noindex !== [], fn ($q) => $q->whereNotIn('id', $noindex))
            ->select(['id', 'updated_at'])
            ->with('translations')
            ->get();

        return $categories->map(fn ($c) => [
            'loc' => rtrim($baseUrl, '/').'/shop?categoryId='.$c->id,
            'lastmod' => $c->updated_at?->toAtomString(),
        ])->all();
    }

    /**
     * @return list<array{loc:string,lastmod:?string}>
     */
    protected function pageEntries(int $tenantId, string $baseUrl): array
    {
        $noindex = $this->noindexIds($tenantId, SeoEntityType::PAGE);

        $pages = CmsPage::where('tenant_id', $tenantId)
            ->published()
            ->when($noindex !== [], fn ($q) => $q->whereNotIn('id', $noindex))
            ->select(['id', 'slug', 'updated_at', 'live_updated_at'])
            ->with('translations')
            ->get();

        $base = rtrim($baseUrl, '/');

        return $pages->flatMap(function (CmsPage $page) use ($base): array {
            $paths = CmsPageSlug::localizedPaths($page->translatedFields());
            if ($paths === [] && CmsPageSlug::valid($page->slug)) {
                $paths = ['en' => CmsPageSlug::path($page->slug)];
            }
            $alternates = array_map(fn (string $path): string => $base.$path, $paths);

            return array_values(array_map(fn (string $location): array => [
                'loc' => $location,
                'lastmod' => ($page->live_updated_at ?? $page->updated_at)?->toAtomString(),
                'alternates' => $alternates,
            ], $alternates));
        })->all();
    }

    /**
     * @return list<array{loc:string,lastmod:?string}>
     */
    protected function brandEntries(int $tenantId, string $baseUrl): array
    {
        $noindex = $this->noindexIds($tenantId, SeoEntityType::BRAND);

        $brands = Brand::where('tenant_id', $tenantId)
            ->when($noindex !== [], fn ($q) => $q->whereNotIn('id', $noindex))
            ->select(['id', 'updated_at'])
            ->with('translations')
            ->get();

        return $brands->map(fn ($b) => [
            'loc' => rtrim($baseUrl, '/').'/shop?brandId='.$b->id,
            'lastmod' => $b->updated_at?->toAtomString(),
        ])->all();
    }

    // ------------------------------------------------------------------
    // XML rendering
    // ------------------------------------------------------------------

    /**
     * @param  list<array{loc:string,lastmod:?string}>  $entries
     */
    protected function renderUrlSet(array $entries): string
    {
        $urls = '';
        foreach ($entries as $entry) {
            $loc = htmlspecialchars($entry['loc'], ENT_XML1);
            $lastmod = $entry['lastmod']
                ? '<lastmod>'.htmlspecialchars($entry['lastmod'], ENT_XML1).'</lastmod>'
                : '';
            $alternates = '';
            foreach ($entry['alternates'] ?? [] as $language => $alternate) {
                $href = htmlspecialchars($alternate, ENT_XML1 | ENT_QUOTES);
                $alternates .= "    <xhtml:link rel=\"alternate\" hreflang=\"{$language}\" href=\"{$href}\"/>\n";
            }
            $urls .= "  <url>\n    <loc>{$loc}</loc>\n{$lastmod}{$alternates}  </url>\n";
        }

        return '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">'."\n"
            .$urls
            .'</urlset>'."\n";
    }

    /**
     * @param  list<string>  $types
     */
    protected function renderIndex(string $baseUrl, array $types): string
    {
        $entries = '';
        foreach ($types as $type) {
            $loc = htmlspecialchars(rtrim($baseUrl, '/')."/sitemap-{$type}.xml", ENT_XML1);
            $lastmod = gmdate('Y-m-d\TH:i:s\Z');
            $entries .= "  <sitemap>\n    <loc>{$loc}</loc>\n    <lastmod>{$lastmod}</lastmod>\n  </sitemap>\n";
        }

        return '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n"
            .$entries
            .'</sitemapindex>'."\n";
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    protected function directory(string $tenantCode): string
    {
        return 'sitemaps/'.$tenantCode;
    }

    /**
     * Best-effort base URL for a tenant's storefront. There is no
     * `tenants.domain` column today; the tenant code is used as a subdomain
     * against a configurable base (`seo.storefront_base_url`, defaulting to
     * `app.url`). The storefront layer (073) owns the real routing.
     */
    protected function tenantBaseUrl(Tenant $tenant): string
    {
        $base = (string) config('seo.storefront_base_url', config('app.url'));

        // If the base already looks like a tenant-specific host, use as-is.
        // Otherwise attach the code as a subdomain.
        $host = strtolower((string) parse_url($base, PHP_URL_HOST));
        $firstLabel = explode('.', $host)[0];
        $code = strtolower((string) $tenant->code);
        if (strtolower((string) config('tenancy.storefront_subdomain_aliases.'.$firstLabel, $firstLabel)) === $code) {
            return rtrim($base, '/');
        }

        return rtrim(preg_replace('#^(https?://)#', '$1'.strtolower((string) $tenant->code).'.', $base), '/');
    }

    /**
     * @return array<int, int>
     */
    protected function noindexIds(int $tenantId, SeoEntityType $type): array
    {
        return $this->metaRepository->noindexEntityIds($tenantId, $type);
    }
}
