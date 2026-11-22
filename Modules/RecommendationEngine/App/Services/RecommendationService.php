<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Services;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Core\App\Services\ReferenceDataCache;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Product\App\Models\Product;
use Modules\RecommendationEngine\App\Contracts\RecommendationServiceInterface;
use Modules\RecommendationEngine\App\Enums\ProductRelationType;
use Modules\RecommendationEngine\App\Enums\RecommendationExclusionScope;
use Modules\RecommendationEngine\App\Enums\RecommendationPlacement;
use Modules\RecommendationEngine\App\Enums\RecommendationRail;
use Modules\RecommendationEngine\App\Jobs\RecordRecommendationImpressionJob;
use Modules\RecommendationEngine\App\Models\ProductRelation;
use Modules\RecommendationEngine\App\Models\RecommendationExclusion;
use Modules\RecommendationEngine\App\Repositories\ProductRelationRepository;
use Modules\RecommendationEngine\App\Repositories\RecommendationExclusionRepository;
use Modules\RecommendationEngine\App\Repositories\RecommendationRankingRepository;

/**
 * Serves the seven recommendation rails, all routed through the same
 * serve-time re-validation core (RecommendationEligibilityChecker —
 * REQ-070-001). Caching stores candidate ids; re-validation runs on every
 * serve (cache hit or miss), so correctness never depends on cache freshness.
 *
 * Nightly jobs (RelatedProductsJob, FrequentlyBoughtTogetherJob,
 * TrendingJob, BestsellersJob) populate the precomputed tables this service
 * reads from. Views update Redis and impression counts are queued.
 *
 * `tenant_id` and `user_id` arrive as typed ints from the controller
 * (resolved from auth context); the service never reads Auth:: directly.
 */
class RecommendationService extends BaseService implements RecommendationServiceInterface
{
    protected RecommendationEligibilityChecker $eligibility;

    public function __construct(
        protected ProductRelationRepository $productRelationRepository,
        protected RecommendationExclusionRepository $exclusionRepository,
        protected RecommendationRankingRepository $rankingRepository,
        protected ReferenceDataCache $referenceCache,
    ) {
        $this->eligibility = App::make(RecommendationEligibilityChecker::class);
    }

    /**
     * Required by BaseService; not used for the rail-specific reads here.
     *
     * Declares the CustomBaseRepository return type so the method stays
     * LSP-compatible with BaseService::getRepository() — ProductRelationRepository
     * extends CustomBaseRepository, so the narrower concrete type is valid.
     */
    protected function getRepository(): CustomBaseRepository
    {
        return $this->productRelationRepository;
    }

    // ---------------------------------------------------------------------
    // Browse rails
    // ---------------------------------------------------------------------

    /**
     * US1 — related products (content similarity) + curated pins.
     * Pins are merged ahead of computed candidates per placement/sort_order
     * and are themselves live-filtered (an unpublished pin is never served).
     */
    public function forProduct(int $productId, int $tenantId, ?RecommendationPlacement $placement = null, ?int $limit = null): Collection
    {
        abort_unless($this->isPublicProduct($productId, $tenantId), 404);
        $limit ??= (int) config('recommendationengine.recommendations.limits.related', 8);
        $buffer = $limit * (int) config('recommendationengine.recommendations.cache.candidate_buffer', 3);

        $scope = "p{$productId}:pl".($placement?->value ?? 'any').":buffer{$buffer}";

        $scores = $this->rememberCandidates('related', $tenantId, $scope, function () use ($productId, $tenantId, $placement, $buffer) {
            // Curated pins first (placement-specific or any-placement).
            $pinnedRows = ProductRelation::where('tenant_id', $tenantId)
                ->where('product_id', $productId)
                ->where('type', ProductRelationType::CURATED)
                ->where(function ($q) use ($placement) {
                    if ($placement) {
                        $q->where('placement', $placement->value)->orWhereNull('placement');
                    }
                })
                ->orderBy('sort_order')
                ->orderByDesc('score')
                ->orderBy('related_product_id')
                ->limit($buffer)
                ->get(['related_product_id', 'score', 'sort_order']);

            $computedRows = ProductRelation::where('tenant_id', $tenantId)
                ->where('product_id', $productId)
                ->where('type', ProductRelationType::SIMILAR)
                ->orderByDesc('score')
                ->orderBy('related_product_id')
                ->limit($buffer)
                ->get(['related_product_id', 'score']);

            // Pins first, then computed (deduped), preserving order.
            return $pinnedRows->pluck('score', 'related_product_id')
                ->union($computedRows->pluck('score', 'related_product_id'));
        });

        return $this->eligibleProducts($scores, $tenantId, RecommendationExclusionScope::SIMILAR, $limit);
    }

    /**
     * US4 — frequently bought together (order co-occurrence).
     */
    public function frequentlyBoughtTogether(int $productId, int $tenantId, ?int $limit = null): Collection
    {
        abort_unless($this->isPublicProduct($productId, $tenantId), 404);
        $limit ??= (int) config('recommendationengine.recommendations.limits.frequently_bought', 5);
        $buffer = $limit * (int) config('recommendationengine.recommendations.cache.candidate_buffer', 3);
        $scores = $this->rememberCandidates('frequently_bought', $tenantId, "p{$productId}:buffer{$buffer}", function () use ($productId, $tenantId, $buffer) {
            return ProductRelation::where('tenant_id', $tenantId)
                ->where('product_id', $productId)
                ->where('type', ProductRelationType::FREQUENTLY_BOUGHT)
                ->orderByDesc('score')
                ->orderBy('related_product_id')
                ->limit($buffer)
                ->pluck('score', 'related_product_id');
        });

        return $this->eligibleProducts($scores, $tenantId, RecommendationExclusionScope::FBT, $limit);
    }

    /**
     * US5 — trending (sales velocity, tenant-global).
     */
    public function trending(int $tenantId, ?int $limit = null): Collection
    {
        $limit ??= (int) config('recommendationengine.recommendations.limits.trending', 10);
        $buffer = $limit * (int) config('recommendationengine.recommendations.cache.candidate_buffer', 3);

        return $this->eligibleProducts($this->trendingScores($tenantId, $buffer), $tenantId, RecommendationExclusionScope::TRENDING, $limit);
    }

    private function trendingScores(int $tenantId, int $buffer): Collection
    {
        return $this->rememberCandidates('trending', $tenantId, "buffer{$buffer}", function () use ($tenantId, $buffer) {
            return DB::table('recommendation_rankings')
                ->where('tenant_id', $tenantId)
                ->where('rail', RecommendationRail::TRENDING->value)
                ->whereNull('scope_key')
                ->orderBy('rank')
                ->limit($buffer)
                ->pluck('score', 'product_id');
        });
    }

    /**
     * US2 — recently viewed (Redis, guest-aware).
     * Reads the capped list, then live-filters (REQ-070-001 applied uniformly).
     */
    public function recentlyViewed(int $tenantId, ?int $userId, ?string $sessionId = null, ?int $limit = null): Collection
    {
        $limit ??= (int) config('recommendationengine.recommendations.limits.recently_viewed', 10);
        $key = $this->recentlyViewedKey($tenantId, $userId, $sessionId);

        // Redis LPUSH keeps newest first at index 0; display newest-first as-is.
        $ids = collect($this->recentlyViewedIds($key, $limit * 3))
            ->filter()
            ->map(fn ($v) => (int) $v)
            ->values();

        $eligibleIds = $this->eligibility->filter(
            $ids,
            $tenantId,
            RecommendationExclusionScope::ALL,
        )->take($limit);

        // No score for recently-viewed; preserve recency order.
        return $this->hydrateProducts($eligibleIds, $tenantId, collect());
    }

    /**
     * US7 — personalized (content-based, single-tenant).
     * Builds a taste profile from the user's own tenant order history; cold
     * start falls back to bestsellers in recently-viewed categories, else
     * trending. No cross-tenant signal leakage (own tenant's orders only).
     */
    public function personalized(int $userId, int $tenantId, ?int $limit = null): Collection
    {
        $limit ??= (int) config('recommendationengine.recommendations.limits.personalized', 10);
        $buffer = $limit * (int) config('recommendationengine.recommendations.cache.candidate_buffer', 3);
        $historyDays = (int) config('recommendationengine.recommendations.windows.personalized_history', 365);
        $purchasedProductIds = $this->userPurchasedProductIds($userId, $tenantId, $historyDays);

        // Taste profile: categories the user has bought into.
        $categoryIds = DB::table('product_category as pc')
            ->join('products as p', 'p.id', '=', 'pc.product_id')
            ->where('p.tenant_id', $tenantId)
            ->whereIn('pc.product_id', $purchasedProductIds)
            ->pluck('pc.category_id')
            ->unique()
            ->values();

        if ($categoryIds->isEmpty()) {
            // Cold start → bestsellers in recently-viewed categories, else trending.
            return $this->personalizedColdStart($userId, $tenantId, $limit, $buffer);
        }

        $candidateRows = Product::published()
            ->join('product_category as pc', 'pc.product_id', '=', 'products.id')
            ->where('products.tenant_id', $tenantId)
            ->whereIn('pc.category_id', $categoryIds)
            ->whereNotIn('products.id', $purchasedProductIds)
            ->select('products.id')->selectRaw('COUNT(DISTINCT pc.category_id) AS score')
            ->groupBy('products.id')
            ->orderByDesc('score')->orderBy('products.id')
            ->limit($buffer)
            ->get();

        $eligibleIds = $this->eligibility->filter(
            $candidateRows->pluck('id'),
            $tenantId,
            RecommendationExclusionScope::PERSONALIZED,
        )->take($limit);

        return $this->hydrateProducts($eligibleIds, $tenantId, $candidateRows->pluck('score', 'id'));
    }

    /**
     * US6 — bestsellers for a category (cold-start fallback source).
     */
    public function bestsellersForCategory(int $tenantId, int $categoryId, ?int $limit = null): Collection
    {
        $limit ??= (int) config('recommendationengine.recommendations.limits.bestseller', 10);
        $buffer = $limit * (int) config('recommendationengine.recommendations.cache.candidate_buffer', 3);
        $scores = $this->rememberCandidates('bestseller', $tenantId, "c{$categoryId}:buffer{$buffer}", function () use ($tenantId, $categoryId, $buffer) {
            return DB::table('recommendation_rankings')
                ->where('tenant_id', $tenantId)
                ->where('rail', RecommendationRail::BESTSELLER->value)
                ->where('scope_key', (string) $categoryId)
                ->orderBy('rank')
                ->limit($buffer)
                ->pluck('score', 'product_id');
        });

        return $this->eligibleProducts($scores, $tenantId, RecommendationExclusionScope::ALL, $limit);
    }

    // ---------------------------------------------------------------------
    // Telemetry (queued — REQ-070-010)
    // ---------------------------------------------------------------------

    public function recordView(int $productId, int $tenantId, ?int $userId, ?string $sessionId = null): void
    {
        $key = $this->recentlyViewedKey($tenantId, $userId, $sessionId);
        if ($key === null || ! $this->isPublicProduct($productId, $tenantId)) {
            return;
        }

        $cap = (int) config('recommendationengine.recommendations.recently_viewed.cap', 50);
        $ttl = (int) config('recommendationengine.recommendations.recently_viewed.ttl', 30 * 24 * 60 * 60);

        // Dedupe (remove any existing entry) then push newest first, cap,
        // refresh TTL. Recently-viewed is a nicety: if Redis is unreachable
        // the view simply is not recorded, rather than the storefront
        // request failing on it.
        $this->withRedis(function () use ($key, $productId, $cap, $ttl): void {
            Redis::lrem($key, 0, $productId);
            Redis::lpush($key, $productId);
            Redis::ltrim($key, 0, $cap - 1);
            Redis::expire($key, $ttl);
        });
    }

    public function recordImpression(int $productId, int $tenantId, RecommendationRail $rail, string $event = 'impression'): void
    {
        if (! in_array($event, ['impression', 'click'], true)
            || ! $this->isPublicProduct($productId, $tenantId)) {
            return;
        }

        RecordRecommendationImpressionJob::dispatch($productId, $tenantId, $rail, $event);
    }

    // ---------------------------------------------------------------------
    // Tenant curation (REQ-070-005)
    // ---------------------------------------------------------------------

    public function pin(int $productId, int $relatedProductId, int $tenantId, ?RecommendationPlacement $placement = null, int $sortOrder = 0): ProductRelation
    {
        $this->requireProductsInTenant($tenantId, [$productId, $relatedProductId]);
        $relation = DB::transaction(function () use ($productId, $relatedProductId, $tenantId, $placement, $sortOrder) {
            return ProductRelation::updateOrCreate(
                [
                    'tenant_id' => $tenantId,
                    'product_id' => $productId,
                    'related_product_id' => $relatedProductId,
                    'type' => ProductRelationType::CURATED,
                ],
                [
                    'placement' => $placement?->value,
                    'sort_order' => $sortOrder,
                    'score' => 1.0,
                ],
            );
        });

        $this->flushForTenant($tenantId);

        return $relation;
    }

    public function unpin(int $productId, int $relatedProductId, int $tenantId, ?RecommendationPlacement $placement = null): void
    {
        $this->requireProductsInTenant($tenantId, [$productId, $relatedProductId]);
        DB::transaction(function () use ($productId, $relatedProductId, $tenantId, $placement) {
            ProductRelation::where('tenant_id', $tenantId)
                ->where('product_id', $productId)
                ->where('related_product_id', $relatedProductId)
                ->where('type', ProductRelationType::CURATED)
                ->when($placement, fn ($q) => $q->where('placement', $placement->value))
                ->delete();
        });

        $this->flushForTenant($tenantId);
    }

    public function exclude(int $productId, RecommendationExclusionScope $scope, int $tenantId): RecommendationExclusion
    {
        $this->requireProductsInTenant($tenantId, [$productId]);
        $exclusion = DB::transaction(function () use ($productId, $scope, $tenantId) {
            return RecommendationExclusion::updateOrCreate(
                [
                    'tenant_id' => $tenantId,
                    'product_id' => $productId,
                    'scope' => $scope->value,
                ],
            );
        });

        $this->flushForTenant($tenantId);

        return $exclusion;
    }

    public function removeExclusion(int $productId, RecommendationExclusionScope $scope, int $tenantId): void
    {
        $this->requireProductsInTenant($tenantId, [$productId]);
        DB::transaction(function () use ($productId, $scope, $tenantId) {
            RecommendationExclusion::where('tenant_id', $tenantId)
                ->where('product_id', $productId)
                ->where('scope', $scope->value)
                ->delete();
        });

        $this->flushForTenant($tenantId);
    }

    public function listExclusions(int $tenantId, int $perPage): LengthAwarePaginator
    {
        return RecommendationExclusion::where('tenant_id', $tenantId)
            ->whereHas('product', fn ($product) => $product->where('products.tenant_id', $tenantId))
            ->with(['product' => fn ($product) => $product->where('products.tenant_id', $tenantId)
                ->select('products.id')->with('translations:id,product_id,locale,name')])
            ->orderBy('id')
            ->paginate($perPage, ['id', 'product_id', 'scope']);
    }

    public function listPins(int $tenantId, int $perPage): LengthAwarePaginator
    {
        $inTenant = fn ($product) => $product->where('products.tenant_id', $tenantId);

        return ProductRelation::query()->where('tenant_id', $tenantId)->where('type', ProductRelationType::CURATED)
            ->whereHas('product', $inTenant)->whereHas('relatedProduct', $inTenant)
            ->with(['product' => fn ($product) => $inTenant($product)->with('translations'),
                'relatedProduct' => fn ($product) => $inTenant($product)->with('translations')])
            ->orderBy('sort_order')->orderBy('id')->paginate(ApiPagination::limit($perPage));
    }

    private function requireProductsInTenant(int $tenantId, array $productIds): void
    {
        abort_unless(Product::query()->where('products.tenant_id', $tenantId)->whereKey($productIds)->count() === count($productIds), 404);
    }

    private function isPublicProduct(int $productId, int $tenantId): bool
    {
        return Product::published()->where('products.tenant_id', $tenantId)->whereKey($productId)->exists();
    }

    /**
     * US performance view (REQ-070-011) — aggregated impressions/clicks per
     * rail/day, scoped to the caller's tenant.
     */
    public function performance(int $tenantId, ?RecommendationRail $rail = null, ?int $days = 30): array
    {
        $days ??= 30;

        $rows = DB::table('recommendation_metrics')
            ->where('tenant_id', $tenantId)
            ->when($rail, fn ($q) => $q->where('rail', $rail->value))
            ->where('day', '>=', now()->subDays($days)->toDateString())
            ->select('rail', 'day', DB::raw('SUM(impressions) as impressions'), DB::raw('SUM(clicks) as clicks'))
            ->groupBy('rail', 'day')
            ->orderBy('day')
            ->get();

        return [
            'days' => $days,
            'rail' => $rail,
            'rows' => $rows,
        ];
    }

    // ---------------------------------------------------------------------
    // BaseServiceInterface — generic CRUD delegates (for resource-style
    // controllers that want list/find on the relation entity).
    // ---------------------------------------------------------------------

    public function getAll(array $filters = [], array $with = [], array $selected = [], ?string $sortBy = null, string $sortDirection = 'desc', $perPage = 15, array $withCount = []): LengthAwarePaginator
    {
        return $this->productRelationRepository->getAll($filters, $with, $selected, $sortBy, $sortDirection, $withCount)
            ->paginate(ApiPagination::limit($perPage));
    }

    public function createOne(array $data): Model
    {
        return ProductRelation::create($data);
    }

    public function findOneById(int $id, array $with = [], array $selected = [], array $withCount = []): Model
    {
        return ProductRelation::with($with)->findOrFail($id);
    }

    // ---------------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------------

    /**
     * Hydrate eligible product ids into the rail payload, preserving the
     * candidate order and attaching scores (when available) and catalog data.
     */
    protected function hydrateProducts(Collection $eligibleIds, int $tenantId, Collection $scores): Collection
    {
        if ($eligibleIds->isEmpty()) {
            return collect();
        }

        $locale = App::getLocale();
        $products = Product::with([
            'translations' => fn ($query) => $query->where('locale', $locale)
                ->select('id', 'product_id', 'locale', 'name', 'slug'),
            'variants:id,product_id,is_active,price',
        ])
            ->where('tenant_id', $tenantId)
            ->whereIn('id', $eligibleIds)
            ->get(['id', 'slug', 'image', 'image_variants'])
            ->keyBy('id');

        return $eligibleIds
            ->map(fn (int $id) => $products->get($id))
            ->filter()
            ->values()
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'name' => $p->translate($locale)?->name,
                'slug' => $p->translate($locale)?->slug ?? $p->slug,
                'price' => $this->minActivePrice($p),
                'image' => $p->image_url ?? $p->image,
                'image_variants' => $p->imageVariantUrls(),
                'score' => $scores->has($p->id) ? (float) $scores->get($p->id) : null,
            ]);
    }

    /**
     * Cheapest active variant price for display, or null.
     */
    protected function minActivePrice(Product $product): ?string
    {
        $variant = $product->variants->first(fn ($v) => $v->is_active && $v->price > 0);

        return $variant?->price;
    }

    private function eligibleProducts(Collection $scores, int $tenantId, RecommendationExclusionScope $scope, int $limit): Collection
    {
        $ids = $this->eligibility->filter($scores->keys(), $tenantId, $scope)->take($limit);

        return $this->hydrateProducts($ids, $tenantId, $scores);
    }

    /** @param \Closure(): Collection $load */
    private function rememberCandidates(string $rail, int $tenantId, string $key, \Closure $load): Collection
    {
        $ttl = (int) config("recommendationengine.recommendations.cache.ttls.{$rail}", 30 * 60);

        return $this->referenceCache->remember('recommendations', $tenantId, "{$rail}:{$key}", $load, $ttl);
    }

    /**
     * Drop every cached rail for one tenant. Called after any curation write.
     */
    public function flushForTenant(int $tenantId): void
    {
        $this->referenceCache->invalidate('recommendations', $tenantId);
    }

    /**
     * The recently-viewed product ids held in Redis, newest first.
     *
     * Redis backs this one rail only. An unreachable (or absent) Redis used
     * to surface as a 500 from every storefront recommendation endpoint,
     * including the ones that do not need it at all; it now degrades to "no
     * recent views".
     *
     * @return array<int, string>
     */
    protected function recentlyViewedIds(?string $key, int $count): array
    {
        if ($key === null) {
            return [];
        }

        return $this->withRedis(static fn (): array => Redis::lrange($key, 0, $count)) ?? [];
    }

    /**
     * Run a Redis call, swallowing a connection failure.
     *
     * @template T
     *
     * @param  \Closure(): T  $callback
     * @return T|null
     */
    protected function withRedis(\Closure $callback)
    {
        try {
            return $callback();
        } catch (\Throwable $e) {
            Log::warning('Recommendations: Redis unavailable, recently-viewed skipped.', [
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    protected function recentlyViewedKey(int $tenantId, ?int $userId, ?string $sessionId): ?string
    {
        if ($userId) {
            return "tenant:{$tenantId}:user:{$userId}:recently_viewed";
        }

        if ($sessionId) {
            return "tenant:{$tenantId}:guest:{$sessionId}:recently_viewed";
        }

        return null;
    }

    /**
     * Product ids the user has actually purchased in this tenant within the
     * history window. Used to both build the taste profile and exclude
     * already-owned products. Tenant-scoped (own orders only — Principle I).
     */
    protected function userPurchasedProductIds(int $userId, int $tenantId, int $historyDays): Collection
    {
        return DB::table('order_items as oi')
            ->join('orders as o', 'o.id', '=', 'oi.order_id')
            ->where('o.tenant_id', $tenantId)
            ->where('oi.tenant_id', $tenantId)
            ->where('o.user_id', $userId)
            ->where('o.payment_status', PaymentStatusCode::PAID->value)
            ->where('o.status', '!=', OrderStatusCode::CANCELLED->value)
            ->where('o.created_at', '>=', now()->subDays($historyDays))
            ->whereNotNull('oi.product_id')
            ->pluck('oi.product_id')
            ->unique()
            ->values();
    }

    /**
     * Cold-start personalization: bestsellers in recently-viewed categories,
     * else tenant trending.
     */
    protected function personalizedColdStart(int $userId, int $tenantId, int $limit, int $buffer): Collection
    {
        // Recently-viewed categories.
        $rvKey = $this->recentlyViewedKey($tenantId, $userId, null);
        $recentProductIds = collect($this->recentlyViewedIds($rvKey, $buffer))
            ->map(fn ($v) => (int) $v);

        $categoryIds = DB::table('product_category as pc')
            ->join('products as p', 'p.id', '=', 'pc.product_id')
            ->where('p.tenant_id', $tenantId)
            ->whereIn('pc.product_id', $recentProductIds)
            ->pluck('pc.category_id')
            ->unique()
            ->values();

        if ($categoryIds->isNotEmpty()) {
            $rows = DB::table('recommendation_rankings')
                ->where('tenant_id', $tenantId)
                ->where('rail', RecommendationRail::BESTSELLER->value)
                ->whereIn('scope_key', $categoryIds->map(fn ($c) => (string) $c))
                ->orderBy('rank')
                ->limit($buffer)
                ->get(['product_id', 'score']);

            if ($rows->isNotEmpty()) {
                $eligibleIds = $this->eligibility->filter($rows->pluck('product_id'), $tenantId, RecommendationExclusionScope::PERSONALIZED)->take($limit);

                return $this->hydrateProducts($eligibleIds, $tenantId, $rows->pluck('score', 'product_id'));
            }
        }

        // Final fallback: tenant trending.
        return $this->eligibleProducts($this->trendingScores($tenantId, $buffer), $tenantId, RecommendationExclusionScope::PERSONALIZED, $limit);
    }
}
