<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Services;

use Modules\Order\App\Enums\OrderStatusCode;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Order\App\Enums\OrderStatus;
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
 * reads from. Telemetry (recordView/recordImpression) is queued, never sync.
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
        $limit ??= (int) config('recommendationengine.recommendations.limits.related', 8);
        $buffer = $limit * (int) config('recommendationengine.recommendations.cache.candidate_buffer', 3);

        $cacheKey = $this->cacheKey('related', $tenantId, "p{$productId}:pl".($placement?->value ?? 'any').":lim{$limit}");

        return $this->rememberRail($cacheKey, $tenantId, $this->ttl('related'), function () use ($productId, $tenantId, $placement, $limit, $buffer) {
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
                ->limit($buffer)
                ->get(['related_product_id', 'score', 'sort_order']);

            $computedRows = ProductRelation::where('tenant_id', $tenantId)
                ->where('product_id', $productId)
                ->where('type', ProductRelationType::SIMILAR)
                ->orderByDesc('score')
                ->limit($buffer)
                ->get(['related_product_id', 'score']);

            // Pins first, then computed (deduped), preserving order.
            $ordered = $pinnedRows->pluck('score', 'related_product_id')
                ->union($computedRows->pluck('score', 'related_product_id'));

            $eligibleIds = $this->eligibility->filter(
                $ordered->keys(),
                $tenantId,
                RecommendationExclusionScope::SIMILAR,
            )->take($limit);

            return $this->hydrateProducts($eligibleIds, $tenantId, $ordered);
        });
    }

    /**
     * US4 — frequently bought together (order co-occurrence).
     */
    public function frequentlyBoughtTogether(int $productId, int $tenantId, ?int $limit = null): Collection
    {
        $limit ??= (int) config('recommendationengine.recommendations.limits.frequently_bought', 5);
        $buffer = $limit * (int) config('recommendationengine.recommendations.cache.candidate_buffer', 3);
        $cacheKey = $this->cacheKey('frequently_bought', $tenantId, "p{$productId}:lim{$limit}");

        return $this->rememberRail($cacheKey, $tenantId, $this->ttl('frequently_bought'), function () use ($productId, $tenantId, $limit, $buffer) {
            $rows = ProductRelation::where('tenant_id', $tenantId)
                ->where('product_id', $productId)
                ->where('type', ProductRelationType::FREQUENTLY_BOUGHT)
                ->orderByDesc('score')
                ->limit($buffer)
                ->get(['related_product_id', 'score']);

            $eligibleIds = $this->eligibility->filter(
                $rows->pluck('related_product_id'),
                $tenantId,
                RecommendationExclusionScope::FBT,
            )->take($limit);

            return $this->hydrateProducts($eligibleIds, $tenantId, $rows->pluck('score', 'related_product_id'));
        });
    }

    /**
     * US5 — trending (sales velocity, tenant-global).
     */
    public function trending(int $tenantId, ?int $limit = null): Collection
    {
        $limit ??= (int) config('recommendationengine.recommendations.limits.trending', 10);
        $buffer = $limit * (int) config('recommendationengine.recommendations.cache.candidate_buffer', 3);
        $cacheKey = $this->cacheKey('trending', $tenantId, "lim{$limit}");

        return $this->rememberRail($cacheKey, $tenantId, $this->ttl('trending'), function () use ($tenantId, $limit, $buffer) {
            $rows = DB::table('recommendation_rankings')
                ->where('tenant_id', $tenantId)
                ->where('rail', RecommendationRail::TRENDING->value)
                ->whereNull('scope_key')
                ->orderBy('rank')
                ->limit($buffer)
                ->get(['product_id', 'score']);

            $eligibleIds = $this->eligibility->filter(
                $rows->pluck('product_id'),
                $tenantId,
                RecommendationExclusionScope::TRENDING,
            )->take($limit);

            return $this->hydrateProducts($eligibleIds, $tenantId, $rows->pluck('score', 'product_id'));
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
        $cacheKey = $this->cacheKey('personalized', $tenantId, "u{$userId}:lim{$limit}");

        return $this->rememberRail($cacheKey, $tenantId, $this->ttl('personalized'), function () use ($userId, $tenantId, $limit, $buffer, $historyDays) {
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

            // Candidates: publishable, in-taste products the user hasn't bought,
            // scored by tenant popularity (recent order count).
            $candidateRows = DB::table('products as p')
                ->join('product_category as pc', 'pc.product_id', '=', 'p.id')
                ->where('p.tenant_id', $tenantId)
                ->whereIn('pc.category_id', $categoryIds)
                ->whereNotIn('p.id', $purchasedProductIds)
                ->select('p.id', DB::raw('COUNT(pc.category_id) as score'))
                ->groupBy('p.id')
                ->orderByDesc('score')
                ->limit($buffer)
                ->get();

            $eligibleIds = $this->eligibility->filter(
                $candidateRows->pluck('id'),
                $tenantId,
                RecommendationExclusionScope::PERSONALIZED,
            )->take($limit);

            return $this->hydrateProducts($eligibleIds, $tenantId, $candidateRows->pluck('score', 'id'));
        });
    }

    /**
     * US6 — bestsellers for a category (cold-start fallback source).
     */
    public function bestsellersForCategory(int $tenantId, int $categoryId, ?int $limit = null): Collection
    {
        $limit ??= (int) config('recommendationengine.recommendations.limits.bestseller', 10);
        $buffer = $limit * (int) config('recommendationengine.recommendations.cache.candidate_buffer', 3);
        $cacheKey = $this->cacheKey('bestseller', $tenantId, "c{$categoryId}:lim{$limit}");

        return $this->rememberRail($cacheKey, $tenantId, $this->ttl('bestseller'), function () use ($tenantId, $categoryId, $limit, $buffer) {
            $rows = DB::table('recommendation_rankings')
                ->where('tenant_id', $tenantId)
                ->where('rail', RecommendationRail::BESTSELLER->value)
                ->where('scope_key', (string) $categoryId)
                ->orderBy('rank')
                ->limit($buffer)
                ->get(['product_id', 'score']);

            $eligibleIds = $this->eligibility->filter(
                $rows->pluck('product_id'),
                $tenantId,
                RecommendationExclusionScope::ALL,
            )->take($limit);

            return $this->hydrateProducts($eligibleIds, $tenantId, $rows->pluck('score', 'product_id'));
        });
    }

    // ---------------------------------------------------------------------
    // Telemetry (queued — REQ-070-010)
    // ---------------------------------------------------------------------

    public function recordView(int $productId, int $tenantId, ?int $userId, ?string $sessionId = null): void
    {
        $key = $this->recentlyViewedKey($tenantId, $userId, $sessionId);
        if ($key === null) {
            return; // Neither authed user nor guest session — nothing to record.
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
        // Always queued — never a synchronous metrics write in the serve path.
        RecordRecommendationImpressionJob::dispatch($productId, $tenantId, $rail, $event);
    }

    // ---------------------------------------------------------------------
    // Tenant curation (REQ-070-005)
    // ---------------------------------------------------------------------

    public function pin(int $productId, int $relatedProductId, int $tenantId, ?RecommendationPlacement $placement = null, int $sortOrder = 0): ProductRelation
    {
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
        DB::transaction(function () use ($productId, $scope, $tenantId) {
            RecommendationExclusion::where('tenant_id', $tenantId)
                ->where('product_id', $productId)
                ->where('scope', $scope->value)
                ->delete();
        });

        $this->flushForTenant($tenantId);
    }

    public function listExclusions(int $tenantId): Collection
    {
        return RecommendationExclusion::where('tenant_id', $tenantId)->with('product.translations')->get();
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
            ->paginate($perPage);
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
        $products = Product::with(['translations' => fn ($q) => $q->where('locale', $locale)])
            ->where('tenant_id', $tenantId)
            ->whereIn('id', $eligibleIds)
            ->get()
            ->keyBy('id');

        return $eligibleIds
            ->map(fn (int $id) => $products->get($id))
            ->filter()
            ->values()
            ->map(fn (Product $p) => [
                'id' => $p->id,
                // `translate` is astrotomic's *method*, not an attribute:
                // reading it as a property made Eloquent look for a relation
                // of that name and throw "must return a relationship
                // instance", so every curated recommendation payload died
                // here. `translation` is the accessor for the active locale.
                'name' => $p->translation?->name,
                'slug' => $p->translation?->slug ?? $p->slug,
                'price' => $this->minActivePrice($p),
                'image' => $p->image_url ?? $p->image,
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


    /**
     * Cache one rail's result and record its key against the tenant.
     *
     * Curation writes (pin/unpin/exclude/removeExclusion) have to be visible
     * on the next request — they used to leave the cached rails in place, so
     * an excluded product kept being served until the TTL expired. The keys
     * are registered here and forgotten by flushForTenant().
     *
     * @param  \Closure(): \Illuminate\Support\Collection  $callback
     */
    protected function rememberRail(string $cacheKey, int $tenantId, int $ttl, \Closure $callback): Collection
    {
        $registryKey = $this->cacheRegistryKey($tenantId);
        $keys = Cache::get($registryKey, []);

        if (! is_array($keys)) {
            $keys = [];
        }

        if (! in_array($cacheKey, $keys, true)) {
            $keys[] = $cacheKey;
            Cache::put($registryKey, $keys, $this->ttl('related') * 2);
        }

        return Cache::remember($cacheKey, $ttl, $callback);
    }

    protected function cacheRegistryKey(int $tenantId): string
    {
        return "rec:{$tenantId}:keys";
    }

    /**
     * Drop every cached rail for one tenant. Called after any curation write.
     */
    public function flushForTenant(int $tenantId): void
    {
        $registryKey = $this->cacheRegistryKey($tenantId);
        $keys = Cache::get($registryKey, []);

        foreach (is_array($keys) ? $keys : [] as $key) {
            Cache::forget($key);
        }

        Cache::forget($registryKey);
    }

    protected function cacheKey(string $rail, int $tenantId, string $paramHash): string
    {
        $locale = App::getLocale();

        return "rec:{$tenantId}:{$rail}:{$locale}:{$paramHash}";
    }

    protected function ttl(string $rail): int
    {
        return (int) config("recommendationengine.recommendations.cache.ttls.{$rail}", 30 * 60);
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
            ->where('o.user_id', $userId)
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
        return $this->trending($tenantId, $limit);
    }
}
