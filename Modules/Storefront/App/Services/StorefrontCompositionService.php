<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Banner\App\Contracts\BannerServiceInterface;
use Modules\Banner\App\Enums\BannerPlacement;
use Modules\Banner\App\resources\User\Banner\BannerResource;
use Modules\Cms\App\Contracts\ContentBlockServiceInterface;
use Modules\Currency\App\Support\CatalogCurrency;
use Modules\FlashSale\App\Contracts\FlashSaleStorefrontInterface;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Inventory\App\Models\InventoryBalance;
use Modules\Product\App\Contracts\ProductServiceInterface;
use Modules\Product\App\Models\AttributeValue;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\RecommendationEngine\App\Contracts\RecommendationServiceInterface;
use Modules\Review\App\Contracts\ReviewServiceInterface;
use Modules\Seo\App\Contracts\SeoServiceInterface;
use Modules\Seo\App\Contracts\SeoStructuredDataServiceInterface;
use Modules\Seo\App\Enums\SeoEntityType;
use Modules\Storefront\App\Contracts\StorefrontCompositionServiceInterface;
use Modules\Storefront\App\Contracts\StorefrontSettingsServiceInterface;
use Modules\Storefront\App\Http\Resources\User\Storefront\AnnouncementBarResource;
use Modules\Storefront\App\Models\StorefrontSettings;
use Modules\Storefront\App\Support\StorefrontCacheKeys;
use Throwable;

/**
 * The public composition / BFF layer (REQ-073-002 / 004 / 005 / 006).
 *
 * Aggregates already-real modules into single, tenant-resolved, cached
 * responses. Every dependency is consumed through its service contract — no
 * sibling business logic is reimplemented here (Constitution Principle II).
 *
 * Hard invariants (enforced everywhere and asserted by TenantLeakTest):
 *   - `tenant_id` never appears in any returned payload (Principle I).
 *   - Only published / active / approved-vendor content is ever serialized.
 *   - Every sub-section degrades to an empty/default state, never a throw.
 *   - `flushForTenant()` touches ONLY the one affected tenant's keys.
 */
class StorefrontCompositionService implements StorefrontCompositionServiceInterface
{
    public function __construct(
        protected StorefrontSettingsServiceInterface $settingsService,
        protected ProductServiceInterface $productService,
        protected BannerServiceInterface $bannerService,
        protected ReviewServiceInterface $reviewService,
        protected RecommendationServiceInterface $recommendationService,
        protected SeoServiceInterface $seoService,
        protected SeoStructuredDataServiceInterface $seoStructuredDataService,
        protected ContentBlockServiceInterface $contentBlockService,
        protected InventoryServiceInterface $inventoryService,
        protected FlashSaleStorefrontInterface $flashSales,
    ) {}

    public function home(int $tenantId, string $locale, int $currencyId): array
    {
        $bundle = $this->rememberForTenant(
            $tenantId,
            StorefrontCacheKeys::home($tenantId, $locale, $currencyId),
            fn () => CatalogCurrency::resolve($currencyId)->present($this->composeHome($tenantId)),
        );

        // Resolve scheduled content after reading the catalog cache, replacing
        // any banner snapshots written by an older version of the composer.
        $at = now('UTC');
        $placements = [BannerPlacement::HOMEPAGE_HERO, BannerPlacement::HOMEPAGE_PROMO];
        $banners = [
            'homepage_hero' => $this->banners('homepage_hero', $tenantId, $at),
            'homepage_promo' => $this->banners('homepage_promo', $tenantId, $at),
        ];
        $bundle['banners'] = $banners;
        $bundle['banner_schedule'] = $this->bannerSchedule($tenantId, $placements, $at);

        foreach ($bundle['sections'] as $index => $section) {
            if ($section['type'] === 'banner_placement') {
                $placement = (string) ($section['placement'] ?? '');
                $bundle['sections'][$index]['banners'] = $banners[$placement] ??= $this->banners($placement, $tenantId, $at);
            }
        }

        $bundle['settings']['announcement_bar'] = AnnouncementBarResource::make(
            $this->settingsService->get($tenantId),
        )->resolve();

        return $bundle;
    }

    public function productDetail(string $slug, int $tenantId, string $locale, int $currencyId): array
    {
        $bundle = $this->rememberForTenant(
            $tenantId,
            StorefrontCacheKeys::product($tenantId, $locale, $currencyId, $slug),
            fn () => CatalogCurrency::resolve($currencyId)->present($this->composeProductDetail($slug, $tenantId)),
        );

        if (isset($bundle['product']['variants'])) {
            $variantIds = array_column($bundle['product']['variants'], 'id');
            $offers = $this->flashSales->forVariants($tenantId, $currencyId, $variantIds);
            foreach ($bundle['product']['variants'] as &$variant) {
                $variant['flash_sale'] = $offers[$variant['id']] ?? null;
            }
            unset($variant);
        }

        if (isset($bundle['product'])) {
            $at = now('UTC');
            $bundle['banners'] = ['product_page_side' => $this->banners('product_page_side', $tenantId, $at)];
            $bundle['banner_schedule'] = $this->bannerSchedule($tenantId, [BannerPlacement::PRODUCT_PAGE_SIDE], $at);
        }

        return $bundle;
    }

    public function facets(int $tenantId, array $filters, int $currencyId = 0): array
    {
        $products = Product::query()->where('tenant_id', $tenantId)->published()->filter($filters)->select('products.id');
        $variants = ProductVariant::query()->where('tenant_id', $tenantId)
            ->whereIn('product_id', $products)->matchingShopOptions($filters);
        $range = (clone $variants)->selectRaw('MIN(price) AS min_price, MAX(price) AS max_price')->first();
        $counts = (clone $variants)->join('product_variant_attributes AS pva', 'pva.variant_id', '=', 'product_variants.id')
            ->groupBy('pva.attribute_value_id')->selectRaw('pva.attribute_value_id, COUNT(DISTINCT product_variants.product_id) AS count')
            ->pluck('count', 'attribute_value_id');
        $attributes = AttributeValue::with(['translations', 'attribute.translations'])
            ->whereIn('id', $counts->keys())->orderBy('attribute_id')->orderBy('sort_order')->get()->map(fn ($v) => [
                'id' => $v->id, 'label' => trim($v->attribute?->name.' '.$v->label.' '.$v->value), 'count' => $counts[$v->id],
            ]);

        $ratingQuery = DB::table('product_rating_summaries')
            ->where('tenant_id', $tenantId)->whereIn('product_id', $products);
        $ratings = $ratingQuery->selectRaw(implode(', ', array_map(
            fn ($n) => "COUNT(CASE WHEN avg_rating >= {$n} THEN 1 END) AS rating_{$n}", range(1, 5)
        )))->first();
        $currency = CatalogCurrency::resolve($currencyId);

        return ['ratings' => array_map(fn ($score) => ['score' => $score, 'count' => (int) $ratings->{'rating_'.$score}], range(1, 5)), 'attributes' => $attributes, 'min_price' => $currency->price($range?->min_price), 'max_price' => $currency->price($range?->max_price), 'currency' => $currency->code];
    }

    public function productListing(array $filters, int $tenantId, string $locale, int $currencyId, int $perPage = 12): array
    {
        // Force the publish gate + tenant scope, then layer user filters.
        $filters = array_merge($filters, [
            'tenantId' => $tenantId,
            'published' => true,
        ]);

        $key = StorefrontCacheKeys::listing($tenantId, $locale, $currencyId, StorefrontCacheKeys::filterHash([...$filters, 'page' => max(1, (int) request()->input('page', 1)), 'per_page' => $perPage]));

        return $this->rememberForTenant(
            $tenantId,
            $key,
            function () use ($filters, $tenantId, $perPage, $currencyId) {
                $currency = CatalogCurrency::resolve($currencyId);

                return $currency->present($this->composeProductListing($currency->bounds($filters), $tenantId, $perPage));
            },
        );
    }

    /**
     * Cache a composed page and record its key against the tenant.
     *
     * Entries used to be written with a plain Cache::remember() while the
     * flush went through `Cache::tags()` — nothing was ever tagged, so on a
     * tag-capable store (redis in production) flushForTenant() forgot
     * nothing at all and a suspended vendor stayed visible until the TTL
     * expired. Writes and the flush now share one explicit registry, which
     * works the same on every store.
     *
     * @param  \Closure(): array<string, mixed>  $callback
     * @return array<string, mixed>
     */
    protected function rememberForTenant(int $tenantId, string $key, \Closure $callback): array
    {
        if (app(\Modules\PriceList\App\Contracts\ContractCatalogInterface::class)->hasRestrictedProducts($tenantId)) {
            return $callback();
        }

        $this->registerTenantCacheKey($tenantId, $key);

        return Cache::remember($key, StorefrontCacheKeys::TTL_SECONDS, $callback);
    }

    protected function registerTenantCacheKey(int $tenantId, string $key): void
    {
        $registryKey = StorefrontCacheKeys::registry($tenantId);
        $keys = Cache::get($registryKey, []);

        if (! is_array($keys)) {
            $keys = [];
        }

        if (in_array($key, $keys, true)) {
            return;
        }

        $keys[] = $key;

        // The registry outlives the entries it points at, so a key written
        // near the end of one TTL window is still flushable in the next.
        Cache::put($registryKey, $keys, StorefrontCacheKeys::TTL_SECONDS * 2);
    }

    public function flushForTenant(int $tenantId): void
    {
        foreach ($this->tenantCacheRegistry($tenantId) as $key) {
            Cache::forget($key);
        }

        Cache::forget(StorefrontCacheKeys::registry($tenantId));
    }

    /**
     * Compose cacheable home content and banner placement references.
     * A tenant with no/empty home_config gets a default.
     *
     * @return array<string, mixed>
     */
    protected function composeHome(int $tenantId): array
    {
        $settings = $this->settingsService->get($tenantId);
        $sections = $settings->home_config['sections'] ?? null;

        if (! is_array($sections) || $sections === []) {
            $sections = $this->defaultHomeSections();
        }

        $resolvedSections = [];
        foreach ($sections as $section) {
            $resolved = $this->resolveSection($section, $tenantId);
            if ($resolved !== null) {
                $resolvedSections[] = $resolved;
            }
        }

        return [
            'sections' => $resolvedSections,
            'content_blocks' => $this->contentBlocks($tenantId),
            'settings' => $this->publicSettingsSubset($settings),
        ];
    }

    /**
     * Compose a product detail page. Returns an empty `product` when the
     * product is not found / not published / belongs to a suspended vendor,
     * so the controller maps it to 404 without a partial payload.
     *
     * @return array<string, mixed>
     */
    protected function composeProductDetail(string $slug, int $tenantId): array
    {
        $product = Product::query()
            ->with(['translations', 'brand.translations', 'categories.translations', 'images', 'variants.translations', 'variants.attributeValues.attribute'])
            ->where('tenant_id', $tenantId)
            // Slugs are translatable and live in product_translations
            // (products.slug is a denormalized convenience that seeders leave
            // NULL) — match either, same rule as UserRepository::slugExistsInTenant.
            ->where(function ($query) use ($slug) {
                $query->where('slug', $slug)
                    ->orWhereHas('translations', fn ($t) => $t->where('slug', $slug));
            })
            ->published()
            ->first();

        if (! $product instanceof Product) {
            return ['product' => null];
        }

        $productId = (int) $product->id;

        $balances = InventoryBalance::query()->atCheckoutLocation()
            ->where('tenant_id', $tenantId)->whereIn('variant_id', $product->variants->filter(fn ($variant) => $variant->is_active && bccomp((string) $variant->price, '0', 2) > 0)->modelKeys())->get()->keyBy('variant_id');
        $available = $balances->map(fn ($balance) => max(0, $balance->available))->all();
        $stockStatus = ! $available ? 'unknown' : (max($available) > 0 ? 'in_stock' : 'out_of_stock');

        return [
            'product' => $this->serializeProduct($product, $stockStatus, $available),
            'rating_summary' => $this->ratingSummary($tenantId, $productId),
            'related_products' => $this->relatedProducts($productId, $tenantId),
            'seo' => $this->productSeo($product, $tenantId),
        ];
    }

    /**
     * Compose a filterable listing — delegates to Product's own filter pipeline
     * (not a divergent reimplementation), then adds category SEO when scoped.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    protected function composeProductListing(array $filters, int $tenantId, int $perPage): array
    {
        $paginator = $this->productService->getAll(
            $filters,
            ['translations', 'brand.translations', 'categories.translations', 'images', 'variants'],
            ['*'],
            null,
            'desc',
            $perPage,
        );

        $items = Collection::make($paginator->items())->map(fn ($product) => $this->serializeProduct($product))->values();

        $seo = ['title' => null, 'description' => null, 'canonical_url' => null, 'json_ld' => null];
        if (! empty($filters['categoryId'])) {
            try {
                $meta = $this->seoService->getMeta(SeoEntityType::CATEGORY, (int) $filters['categoryId'], $tenantId);
                $seo = $this->normalizeSeo($meta, null);
            } catch (Throwable) {
                // Seo unavailable — degrade to empty SEO.
            }
        }

        return [
            'data' => $items,
            'pagination' => [
                'total' => $paginator->total(),
                'per_page' => $paginator->perPage(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
            ],
            'seo' => $seo,
        ];
    }

    /**
     * Resolve a single home_config section to real content.
     *
     * @param  array<string, mixed>  $section
     * @return array<string, mixed>|null
     */
    protected function resolveSection(array $section, int $tenantId): ?array
    {
        $type = $section['type'] ?? null;

        return match ($type) {
            'banner_placement' => [
                'type' => 'banner_placement',
                'placement' => $section['placement'] ?? null,
            ],
            'featured_category' => $this->featuredCategorySection($section, $tenantId),
            'featured_products' => $this->featuredProductsSection($section, $tenantId),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $section
     * @return array<string, mixed>|null
     */
    protected function featuredCategorySection(array $section, int $tenantId): ?array
    {
        $categoryId = (int) ($section['category_id'] ?? 0);
        if ($categoryId <= 0) {
            return null;
        }

        $limit = (int) ($section['limit'] ?? 8);

        try {
            $paginator = $this->productService->getAll(
                ['tenantId' => $tenantId, 'published' => true, 'categoryId' => $categoryId],
                ['translations', 'images', 'variants'],
                ['*'],
                null,
                'desc',
                $limit,
            );

            return [
                'type' => 'featured_category',
                'category_id' => $categoryId,
                'label' => $section['label'] ?? null,
                'products' => Collection::make($paginator->items())->map(fn ($p) => $this->serializeProduct($p))->values(),
            ];
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $section
     * @return array<string, mixed>
     */
    protected function featuredProductsSection(array $section, int $tenantId): array
    {
        $limit = (int) ($section['limit'] ?? 10);

        try {
            $paginator = $this->productService->getAll(
                ['tenantId' => $tenantId, 'published' => true, 'isFeatured' => 1],
                ['translations', 'images', 'variants'],
                ['*'],
                null,
                'desc',
                $limit,
            );

            $products = Collection::make($paginator->items())->map(fn ($p) => $this->serializeProduct($p))->values();
        } catch (Throwable) {
            $products = Collection::make([]);
        }

        return [
            'type' => 'featured_products',
            'label' => $section['label'] ?? null,
            'products' => $products,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function defaultHomeSections(): array
    {
        return [
            ['type' => 'banner_placement', 'placement' => 'homepage_hero'],
            ['type' => 'featured_products', 'label' => null, 'limit' => 10],
        ];
    }

    /**
     * Serialize a product for a composed payload, stripping every internal
     * field (tenant_id, vendor_id, cost_price, moderation internals).
     *
     * @return array<string, mixed>
     */
    protected function serializeProduct(Product $product, ?string $stockStatus = null, array $available = []): array
    {
        $translation = $product->translation?->toArray() ?? $product->translations->first()?->toArray() ?? [];

        return [
            'id' => $product->id,
            'slug' => $translation['slug'] ?? $product->slug,
            'sku' => $product->sku,
            'name' => $translation['name'] ?? null,
            'description' => $translation['description'] ?? null,
            'short_description' => $translation['short_description'] ?? null,
            'image_url' => $product->image_url ?? null,
            'images' => $product->images->map(fn ($i) => [
                'id' => $i->id,
                'url' => $i->image_url ?? $i->path ?? null,
                'alt_text' => $i->alt_text ?? null,
                'sort_order' => $i->sort_order ?? 0,
            ])->values(),
            'variants' => $product->variants->filter(fn ($v) => $v->is_active && bccomp((string) $v->price, '0', 2) > 0)->map(fn ($v) => [
                'id' => $v->id,
                'sku' => $v->sku,
                'price' => $v->price,
                'compare_at_price' => $v->compare_at_price,
                'is_active' => (bool) $v->is_active,
                'quantity_available' => $available[$v->id] ?? null,
                'attribute_values' => $v->relationLoaded('attributeValues') ? $v->attributeValues->map(fn ($attr) => [
                    'label' => $attr->label, 'value' => $attr->value, 'color_hex' => $attr->color_hex,
                ])->values() : [],
            ])->values(),
            'stock_status' => $stockStatus,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function ratingSummary(int $tenantId, int $productId): array
    {
        try {
            $summary = $this->reviewService->ratingSummary($tenantId, $productId);

            return [
                'avg_rating' => $summary['avg_rating'] ?? 0,
                'review_count' => $summary['review_count'] ?? 0,
            ];
        } catch (Throwable) {
            return ['avg_rating' => 0, 'review_count' => 0];
        }
    }

    /**
     * @return array<int, mixed>
     */
    protected function relatedProducts(int $productId, int $tenantId): array
    {
        try {
            return $this->recommendationService->forProduct($productId, $tenantId)
                ->map(fn ($p) => $this->serializeProduct($p))
                ->values()
                ->all();
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @param  Product  $product
     * @return array<string, mixed>
     */
    protected function productSeo($product, int $tenantId): array
    {
        try {
            $meta = $this->seoService->getMeta(SeoEntityType::PRODUCT, (int) $product->id, $tenantId);
            $jsonLd = $this->seoStructuredDataService->forProductJsonLd($product);

            return $this->normalizeSeo($meta, $jsonLd);
        } catch (Throwable) {
            return ['title' => null, 'description' => null, 'canonical_url' => null, 'json_ld' => null];
        }
    }

    /**
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    protected function normalizeSeo(array $meta, mixed $jsonLd): array
    {
        return [
            'title' => $meta['title'] ?? null,
            'description' => $meta['description'] ?? null,
            'canonical_url' => $meta['canonical_url'] ?? null,
            'og_image' => $meta['og_image_url'] ?? $meta['og_image'] ?? null,
            'noindex' => (bool) ($meta['noindex'] ?? false),
            'json_ld' => $jsonLd,
        ];
    }

    /**
     * @return array<int, mixed>
     */
    protected function banners(string $placement, int $tenantId, CarbonInterface $at): array
    {
        if ($placement === '') {
            return [];
        }

        try {
            $banners = $this->bannerService->getActiveBanners($placement, $tenantId, $at);

            return BannerResource::collection($banners)->resolve();
        } catch (Throwable) {
            return [];
        }
    }

    /** @param list<BannerPlacement> $placements */
    private function bannerSchedule(int $tenantId, array $placements, CarbonInterface $at): array
    {
        try {
            $nextStart = $this->bannerService->nextStartAt($placements, $tenantId, $at);
        } catch (Throwable) {
            $nextStart = null;
        }

        return ['server_time' => $at->toISOString(), 'next_start_at' => $nextStart];
    }

    /**
     * @return array<int, mixed>
     */
    protected function contentBlocks(int $tenantId): array
    {
        try {
            return $this->contentBlockService->getActiveForTenant($tenantId)
                ->map(function ($block) {
                    // Storefront card contract: `title` (first line) + `body`
                    // (the rest). Blocks are seeded as "Title\nBody"; a block
                    // with no line break is all body.
                    $content = $block->content ?? null;
                    $split = $content === null ? [null, null] : explode("\n", $content, 2);

                    return [
                        'id' => $block->id,
                        'key' => $block->key,
                        'type' => $block->type,
                        'title' => $split[0] ?? null,
                        'body' => $split[1] ?? null,
                        'content' => $content,
                    ];
                })
                ->values()
                ->all();
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Public-safe settings subset — never includes maintenance_mode internals
     * or tenant_id. Time-sensitive announcement data is added after the cache read.
     *
     * @param  StorefrontSettings  $settings
     * @return array<string, mixed>
     */
    protected function publicSettingsSubset($settings): array
    {
        return [
            'guest_checkout_enabled' => (bool) $settings->guest_checkout_enabled,
            'branding' => [
                'logo_url' => $settings->logo_url,
                'favicon_url' => $settings->favicon_url,
            ],
            'social_links' => $settings->social_links,
            'footer_copyright_text' => $settings->footer_copyright_text,
            'cookie_consent_enabled' => (bool) $settings->cookie_consent_enabled,
        ];
    }

    /**
     * The registry of cache keys set for a tenant this request lifetime.
     *
     * The array cache store is process-local, so a per-request registry is
     * sufficient for the test environment; tag-capable stores (redis/memcached)
     * would use Cache::tags([tenantPrefix])->flush() instead. This is the
     * documented Edge-Case fallback in research R4.
     *
     * @return array<int, string>
     */
    /**
     * The keys this tenant's composed pages are cached under.
     *
     * Read from the explicit registry written by rememberForTenant(), so the
     * flush is exact on every store — no tags, no whole-store Cache::flush()
     * that would take every other tenant's pages with it.
     *
     * @return array<int, string>
     */
    protected function tenantCacheRegistry(int $tenantId): array
    {
        $keys = Cache::get(StorefrontCacheKeys::registry($tenantId), []);

        return is_array($keys) ? array_values(array_filter($keys, 'is_string')) : [];
    }
}
