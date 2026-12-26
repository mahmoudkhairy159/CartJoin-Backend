<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Services;

use App\Support\ApiPagination;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Search\App\Services\SearchClickService;
use Modules\Search\App\Services\SearchQueryRecorder;
use Modules\Banner\App\Contracts\BannerServiceInterface;
use Modules\Banner\App\Enums\BannerPlacement;
use Modules\Banner\App\resources\User\Banner\BannerResource;
use Modules\Core\App\Services\ReferenceDataCache;
use Modules\Currency\App\Support\CatalogCurrency;
use Modules\FlashSale\App\Contracts\FlashSaleStorefrontInterface;
use Modules\Inventory\App\Models\InventoryBalance;
use Modules\Product\App\Contracts\ProductServiceInterface;
use Modules\Product\App\Filters\ProductFilter;
use Modules\Product\App\Models\AttributeValue;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Product\App\Support\StorefrontProductProjection;
use Modules\Seo\App\Contracts\SeoServiceInterface;
use Modules\Seo\App\Contracts\SeoStructuredDataServiceInterface;
use Modules\Seo\App\Enums\SeoEntityType;
use Modules\Seo\App\Support\ProductIndexability;
use Modules\Seo\App\Support\StorefrontSeoUrls;
use Modules\Storefront\App\Contracts\StorefrontCompositionServiceInterface;
use Modules\Storefront\App\Contracts\StorefrontDesignServiceInterface;
use Modules\Storefront\App\Contracts\StorefrontSettingsServiceInterface;
use Modules\Storefront\App\Http\Resources\User\Storefront\AnnouncementBarResource;
use Modules\Storefront\App\Models\StorefrontSettings;
use Throwable;

/**
 * The public composition / BFF layer (REQ-073-002 / 004 / 005 / 006).
 *
 * Aggregates domain reads into single tenant-resolved responses.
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
        protected SeoServiceInterface $seoService,
        protected SeoStructuredDataServiceInterface $seoStructuredDataService,
        protected FlashSaleStorefrontInterface $flashSales,
        protected ReferenceDataCache $referenceCache,
        protected StorefrontDesignServiceInterface $designService,
    ) {}

    public function home(int $tenantId, string $locale, int $currencyId): array
    {
        $settings = $this->referenceCache->remember(
            'storefront',
            $tenantId,
            'home-settings',
            fn () => $this->settingsService->get($tenantId),
        );
        $design = $this->designService->published($tenantId);
        $publishedSections = $design->home_config['sections'] ?? null;
        $usesCustomLayout = is_array($publishedSections) && array_is_list($publishedSections) && $publishedSections !== [];
        $bundle = CatalogCurrency::resolve($currencyId)->present(
            $this->composeHome($tenantId, $locale, $settings, $usesCustomLayout ? $publishedSections : null),
        );
        $bundle['uses_custom_layout'] = $usesCustomLayout;
        $bundle['settings']['design'] = $design;
        $bundle['seo'] = app(StorefrontSeoUrls::class)->present($tenantId, $locale, StorefrontSeoUrls::localizedPaths('/'), [
            'title' => $design->site_name ?? null,
            'description' => ($design->sections['hero'] ?? true) ? ($design->hero[$locale]['description'] ?? null) : null,
            'og_image_url' => $design->chrome['share_image_url'] ?? null,
        ]);
        $bundle['sponsored_products'] = app(\Modules\Vendor\App\Services\SellerPlacements::class)->visible($tenantId)
            ->map(fn (Product $product): array => ['id' => $product->id, 'name' => $product->name, 'slug' => $product->slug])->all();

        // Schedule eligibility and offers depend on the current time and catalog.
        $at = now('UTC');
        $placements = [BannerPlacement::HOMEPAGE_HERO, BannerPlacement::HOMEPAGE_PROMO];
        $banners = [
            'homepage_hero' => $this->banners('homepage_hero', $tenantId, $at),
            'homepage_promo' => $this->banners('homepage_promo', $tenantId, $at),
        ];
        $bundle['banners'] = $banners;
        $bundle['banner_schedule'] = $this->bannerSchedule($tenantId, $placements, $at);
        $bundle['sections'] = $this->attachBannerSections($bundle['sections'], $tenantId, $at, $banners);
        $bundle['settings']['announcement_bar'] = AnnouncementBarResource::make(
            $settings, $design->announcement_text[$locale] ?? null,
        )->resolve();

        return $bundle;
    }

    public function previewHomeLayout(int $tenantId, string $locale, array $homeConfig): array
    {
        $sections = $homeConfig['sections'] ?? [];
        $bundle = CatalogCurrency::resolve(0)->present([
            'sections' => $this->resolveHomeSections($sections, $tenantId, $locale),
        ]);

        return [
            'uses_custom_layout' => $sections !== [],
            'sections' => $this->attachBannerSections($bundle['sections'], $tenantId, now('UTC')),
        ];
    }

    public function productDetail(string $slug, int $tenantId, string $locale, int $currencyId): array
    {
        $bundle = CatalogCurrency::resolve($currencyId)->present($this->composeProductDetail($slug, $tenantId, $locale));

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
        $filters = $this->applyKeywordFilters($filters, rankByRelevance: false);
        $filters = array_merge($filters, ['tenantId' => $tenantId, 'categoryIncludeDescendants' => true]);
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

    public function productListing(array $filters, int $tenantId, string $locale, int $currencyId, int $perPage = 12, ?int $shoppingJourneyId = null): array
    {
        $seoFilters = $filters;
        unset($filters['page']);
        $filters = $this->applyKeywordFilters($filters, rankByRelevance: in_array($filters['sort'] ?? null, [null, 'relevance'], true));
        // Force the publish gate + tenant scope, then layer user filters.
        $filters = array_merge($filters, [
            'tenantId' => $tenantId,
            'published' => true,
            // Shop category filter also matches products in descendant categories.
            'categoryIncludeDescendants' => true,
        ]);

        $currency = CatalogCurrency::resolve($currencyId);

        $filters = $currency->bounds($filters);
        $listing = $this->composeProductListing($filters, $tenantId, $perPage);

        if (isset($filters['searchContent']) && $listing['pagination']['current_page'] === 1) {
            $searchFilters = array_intersect_key($filters, array_flip([
                'categoryId', 'brandId', 'vendorId', 'attributeValueId', 'minRating', 'minPrice', 'maxPrice', 'inStock',
            ]));
            $eventId = app(SearchQueryRecorder::class)->record(
                $tenantId, $filters['searchContent'], $listing['pagination']['total'], $searchFilters, 'shop',
                clickEligible: $shoppingJourneyId !== null,
            );
            if ($eventId !== null && $shoppingJourneyId !== null && $listing['data']->isNotEmpty()) {
                $listing['search_click_proof'] = app(SearchClickService::class)->proof(
                    $tenantId, $shoppingJourneyId, $eventId, $listing['data']->pluck('id')->map(fn ($id): int => (int) $id)->all(),
                );
            }
        }
        $listing['seo'] = $this->listingSeo($seoFilters, $tenantId, $locale);

        return $currency->present($listing);
    }

    private function applyKeywordFilters(array $filters, bool $rankByRelevance): array
    {
        $search = $filters['search'] ?? null;
        unset($filters['search']);
        if (is_string($search) && trim($search) !== '') {
            $filters['searchContent'] = mb_substr(trim($search), 0, 255);
            if ($rankByRelevance) {
                $filters['relevance'] = $filters['searchContent'];
            }
        }

        return $filters;
    }

    public function flushForTenant(int $tenantId): void
    {
        $this->referenceCache->invalidate('storefront', $tenantId);
    }

    /**
     * Compose current home content and banner placement references.
     * A tenant with no/empty home_config gets a default.
     *
     * @return array<string, mixed>
     */
    protected function composeHome(int $tenantId, string $locale, StorefrontSettings $settings, ?array $publishedSections = null): array
    {
        $sections = $publishedSections ?? $settings->home_config['sections'] ?? null;

        if (! is_array($sections) || $sections === []) {
            $sections = $this->defaultHomeSections();
        }

        return [
            'sections' => $this->resolveHomeSections($sections, $tenantId, $locale),
            'settings' => $this->publicSettingsSubset($settings),
        ];
    }

    private function resolveHomeSections(array $sections, int $tenantId, string $locale): array
    {
        $resolvedSections = [];
        foreach ($sections as $section) {
            if (! is_array($section)) {
                continue;
            }
            $label = $section['labels'][$locale] ?? null;
            if (is_string($label) && trim($label) !== '') {
                $section['label'] = $label;
            }
            $resolved = $this->resolveSection($section, $tenantId);
            if ($resolved !== null) {
                $resolvedSections[] = $resolved;
            }
        }

        return $resolvedSections;
    }

    private function attachBannerSections(array $sections, int $tenantId, CarbonInterface $at, array $banners = []): array
    {
        foreach ($sections as $index => $section) {
            if ($section['type'] === 'banner_placement') {
                $placement = (string) ($section['placement'] ?? '');
                $sections[$index]['banners'] = $banners[$placement] ??= $this->banners($placement, $tenantId, $at);
            }
        }

        return $sections;
    }

    public function hasPublishedProduct(string $slug, int $tenantId): bool
    {
        return $this->publishedProduct($slug, $tenantId)->exists();
    }

    private function publishedProduct(string $slug, int $tenantId): Builder
    {
        return Product::query()->where('tenant_id', $tenantId)
            ->where(function (Builder $query) use ($slug): void {
                // Seeded products may have only a translated slug.
                $query->where('slug', $slug)
                    ->orWhereHas('translations', fn ($t) => $t->where('slug', $slug));
            })
            ->published();
    }

    /**
     * Compose a product detail page. Returns an empty `product` when the
     * product is not found / not published / belongs to a suspended vendor,
     * so the controller maps it to 404 without a partial payload.
     *
     * @return array<string, mixed>
     */
    protected function composeProductDetail(string $slug, int $tenantId, string $locale): array
    {
        $product = $this->publishedProduct($slug, $tenantId)
            ->select([...StorefrontProductProjection::CARD_COLUMNS, 'products.tenant_id'])
            ->with([
                'translations:id,product_id,locale,name,slug,description,short_description,meta_title,meta_description',
                'images:id,product_id,path,image_variants,alt_text,sort_order,is_primary',
                'variants:id,product_id,sku,price,compare_at_price,is_active',
                'variants.attributeValues:id,color_hex',
                'variants.attributeValues.translations:id,attribute_value_id,locale,label,value',
            ])
            ->orderByRaw('CASE WHEN products.slug = ? THEN 0 ELSE 1 END', [$slug])
            ->orderBy('products.id')
            ->first();

        if (! $product instanceof Product) {
            return ['product' => null];
        }

        $balances = InventoryBalance::query()->atCheckoutLocation()
            ->where('tenant_id', $tenantId)
            ->whereIn('variant_id', $product->variants->filter(fn ($variant) => $variant->is_active && bccomp((string) $variant->price, '0', 2) > 0)->modelKeys())
            ->get(['variant_id', 'on_hand', 'reserved'])->keyBy('variant_id');
        $available = $balances->map(fn ($balance) => max(0, $balance->available))->all();
        $stockStatus = ! $available ? 'unknown' : (max($available) > 0 ? 'in_stock' : 'out_of_stock');

        return [
            'product' => $this->serializeProduct($product, $stockStatus, $available),
            'seo' => $this->productSeo($product, $tenantId, $locale, $available),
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
            StorefrontProductProjection::CARD_RELATIONS,
            StorefrontProductProjection::CARD_COLUMNS,
            null,
            'desc',
            $perPage,
        );

        $items = Collection::make($paginator->items())->map(fn ($product) => $this->serializeProduct($product))->values();

        return [
            'data' => $items,
            'pagination' => ApiPagination::metadata($paginator),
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
                StorefrontProductProjection::CARD_RELATIONS,
                StorefrontProductProjection::CARD_COLUMNS,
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
                StorefrontProductProjection::CARD_RELATIONS,
                StorefrontProductProjection::CARD_COLUMNS,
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
        $translation = $product->translate() ?? $product->translations->first();
        $isDetail = $stockStatus !== null;

        return [
            'id' => $product->id,
            'slug' => $translation?->slug ?? $product->slug,
            'sku' => $product->sku,
            'name' => $translation?->name,
            'image_url' => $product->image_url ?? null,
            'image_variants' => $product->imageVariantUrls(),
            'images' => $product->images->map(fn ($i) => [
                'id' => $i->id,
                'url' => $i->url ?? $i->path,
                'image_variants' => $i->imageVariantUrls(),
                'alt_text' => $i->alt_text ?? null,
                'sort_order' => $i->sort_order ?? 0,
                'is_primary' => (bool) $i->is_primary,
            ])->values(),
            'variants' => $product->variants->filter(fn ($v) => $v->is_active && bccomp((string) $v->price, '0', 2) > 0)->map(fn ($v) => [
                'id' => $v->id,
                'sku' => $v->sku,
                'price' => $v->price,
                'compare_at_price' => $v->compare_at_price,
                'is_active' => (bool) $v->is_active,
            ] + ($isDetail ? [
                'quantity_available' => $available[$v->id] ?? null,
                'attribute_values' => $v->relationLoaded('attributeValues') ? $v->attributeValues->map(fn ($attr) => [
                    'label' => $attr->label, 'value' => $attr->value, 'color_hex' => $attr->color_hex,
                ])->values() : [],
            ] : []))->values(),
        ] + ($isDetail ? [
            'description' => $translation?->description,
            'short_description' => $translation?->short_description,
            'meta_title' => $translation?->meta_title,
            'meta_description' => $translation?->meta_description,
            'stock_status' => $stockStatus,
        ] : []);
    }

    /**
     * @param  Product  $product
     * @return array<string, mixed>
     */
    protected function productSeo(Product $product, int $tenantId, string $locale, array $available): array
    {
        $paths = StorefrontSeoUrls::productPaths($product);
        $contentLocale = isset($paths[$locale]) ? $locale : (array_key_first($paths) ?? $locale);
        $meta = $this->seoService->getMeta(SeoEntityType::PRODUCT, (int) $product->id, $tenantId, $contentLocale);
        if ($available !== [] && max($available) === 0 && app(ProductIndexability::class)->hidesOutOfStock($tenantId)) {
            $meta['noindex'] = true;
        }
        $jsonLd = $this->seoStructuredDataService->forProductJsonLd($product, $available, $contentLocale);

        return app(StorefrontSeoUrls::class)->present($tenantId, $contentLocale, $paths, $meta, $jsonLd)
            + ['content_locale' => $contentLocale];
    }

    private function listingSeo(array $filters, int $tenantId, string $locale): array
    {
        $categories = ProductFilter::idList($filters['categoryId'] ?? null);
        $brands = ProductFilter::idList($filters['brandId'] ?? null);
        $type = count($categories) === 1 && $brands === [] ? SeoEntityType::CATEGORY
            : (count($brands) === 1 && $categories === [] ? SeoEntityType::BRAND : null);
        $id = $categories[0] ?? $brands[0] ?? null;
        $query = $type === null ? [] : [($type === SeoEntityType::CATEGORY ? 'categoryId' : 'brandId') => $id];
        $otherFilters = array_filter(
            array_diff_key($filters, array_flip(['categoryId', 'brandId', 'page'])),
            static fn ($value): bool => $value !== null && $value !== '' && $value !== [],
        );
        $clean = $otherFilters === [] && (int) ($filters['page'] ?? 1) <= 1
            && ($type !== null || ($categories === [] && $brands === []));
        $meta = [];
        if ($clean && $type !== null && $this->seoService->hasMetaEntity($type, $id, $tenantId)) {
            $meta = $this->seoService->getMeta($type, $id, $tenantId, $locale);
        } elseif (! $clean || $type !== null) {
            $meta['noindex'] = true;
        }

        return app(StorefrontSeoUrls::class)->present($tenantId, $locale, StorefrontSeoUrls::localizedPaths('/shop', $query), $meta);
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
}
