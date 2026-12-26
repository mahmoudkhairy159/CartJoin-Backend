<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Modules\BaseModule\App\Services\BaseService;
use Modules\Core\App\Services\ReferenceDataCache;
use Modules\Product\App\Models\Product;
use Modules\RecommendationEngine\App\Contracts\ProductRelationRepositoryInterface;
use Modules\RecommendationEngine\App\Contracts\RecommendationCatalogRepositoryInterface;
use Modules\RecommendationEngine\App\Contracts\RecommendationExclusionRepositoryInterface;
use Modules\RecommendationEngine\App\Contracts\RecommendationRankingRepositoryInterface;
use Modules\RecommendationEngine\App\Contracts\RecommendationServiceInterface;
use Modules\RecommendationEngine\App\Enums\ProductRelationType;
use Modules\RecommendationEngine\App\Enums\RecommendationExclusionScope;
use Modules\RecommendationEngine\App\Enums\RecommendationPlacement;
use Modules\RecommendationEngine\App\Enums\RecommendationRail;
use Modules\RecommendationEngine\App\Jobs\RecordRecommendationImpressionJob;
use Modules\RecommendationEngine\App\Models\ProductRelation;
use Modules\RecommendationEngine\App\Models\RecommendationExclusion;

/**
 * Serves recommendation rails through a shared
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
    public function __construct(
        private readonly ProductRelationRepositoryInterface $productRelationRepository,
        private readonly RecommendationExclusionRepositoryInterface $exclusionRepository,
        private readonly RecommendationRankingRepositoryInterface $rankingRepository,
        private readonly RecommendationCatalogRepositoryInterface $catalog,
        private readonly RecommendationEligibilityChecker $eligibility,
        private readonly ReferenceDataCache $referenceCache,
    ) {}

    protected function getRepository(): ProductRelationRepositoryInterface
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
            $pins = $this->productRelationRepository->scores($tenantId, $productId, ProductRelationType::CURATED, $buffer, $placement);
            $similar = $this->productRelationRepository->scores($tenantId, $productId, ProductRelationType::SIMILAR, $buffer);

            // The pinned score and position win on duplicate product IDs.
            return $pins->union($similar);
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
        $scores = $this->rememberCandidates('frequently_bought', $tenantId, "p{$productId}:buffer{$buffer}",
            fn () => $this->productRelationRepository->scores($tenantId, $productId, ProductRelationType::FREQUENTLY_BOUGHT, $buffer));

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
        return $this->rememberCandidates('trending', $tenantId, "buffer{$buffer}",
            fn () => $this->rankingRepository->trending($tenantId, $buffer));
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
        $purchasedProductIds = $this->catalog->userPurchasedProductIds($userId, $tenantId, $historyDays);
        $categoryIds = $this->catalog->categoryIds($tenantId, $purchasedProductIds);

        if ($categoryIds->isEmpty()) {
            // Cold start → bestsellers in recently-viewed categories, else trending.
            return $this->personalizedColdStart($userId, $tenantId, $limit, $buffer);
        }

        $scores = $this->catalog->personalizedScores($tenantId, $categoryIds, $purchasedProductIds, $buffer);

        return $this->eligibleProducts($scores, $tenantId, RecommendationExclusionScope::PERSONALIZED, $limit);
    }

    /**
     * US6 — bestsellers for a category (cold-start fallback source).
     */
    public function bestsellersForCategory(int $tenantId, int $categoryId, ?int $limit = null): Collection
    {
        if (! $this->catalog->ownsCategory($tenantId, $categoryId)) {
            return collect();
        }

        $limit ??= (int) config('recommendationengine.recommendations.limits.bestseller', 10);
        $buffer = $limit * (int) config('recommendationengine.recommendations.cache.candidate_buffer', 3);
        $scores = $this->rememberCandidates('bestseller', $tenantId, "c{$categoryId}:buffer{$buffer}",
            fn () => $this->rankingRepository->bestsellers($tenantId, [$categoryId], $buffer));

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
        $relation = DB::transaction(fn () => $this->productRelationRepository
            ->savePin($tenantId, $productId, $relatedProductId, $placement, $sortOrder));

        $this->flushForTenant($tenantId);

        return $relation;
    }

    public function unpin(int $productId, int $relatedProductId, int $tenantId, ?RecommendationPlacement $placement = null): void
    {
        $this->requireProductsInTenant($tenantId, [$productId, $relatedProductId]);
        DB::transaction(fn () => $this->productRelationRepository->removePin($tenantId, $productId, $relatedProductId, $placement));

        $this->flushForTenant($tenantId);
    }

    public function exclude(int $productId, RecommendationExclusionScope $scope, int $tenantId): RecommendationExclusion
    {
        $this->requireProductsInTenant($tenantId, [$productId]);
        $exclusion = DB::transaction(fn () => $this->exclusionRepository->saveExclusion($tenantId, $productId, $scope));

        $this->flushForTenant($tenantId);

        return $exclusion;
    }

    public function removeExclusion(int $productId, RecommendationExclusionScope $scope, int $tenantId): void
    {
        $this->requireProductsInTenant($tenantId, [$productId]);
        DB::transaction(fn () => $this->exclusionRepository->removeExclusion($tenantId, $productId, $scope));

        $this->flushForTenant($tenantId);
    }

    public function listExclusions(int $tenantId, int $perPage): LengthAwarePaginator
    {
        return $this->exclusionRepository->listExclusions($tenantId, $perPage);
    }

    public function listPins(int $tenantId, int $perPage): LengthAwarePaginator
    {
        return $this->productRelationRepository->listPins($tenantId, $perPage);
    }

    private function requireProductsInTenant(int $tenantId, array $productIds): void
    {
        abort_unless($this->catalog->ownsProducts($tenantId, $productIds), 404);
    }

    public function isPublicProduct(int $productId, int $tenantId): bool
    {
        return $this->catalog->isPublicProduct($productId, $tenantId);
    }

    /**
     * US performance view (REQ-070-011) — aggregated impressions/clicks per
     * rail/day, scoped to the caller's tenant.
     */
    public function performance(int $tenantId, ?RecommendationRail $rail = null, ?int $days = 30): array
    {
        $days ??= 30;

        return [
            'days' => $days,
            'rail' => $rail,
            'rows' => $this->rankingRepository->dailyMetrics($tenantId, $rail, $days),
        ];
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
        $products = $this->catalog->cards($eligibleIds, $tenantId, $locale);

        return $eligibleIds
            ->map(fn (int $id) => $products->get($id))
            ->filter()
            ->values()
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'name' => $p->translate($locale)?->name,
                'slug' => $p->translate($locale)?->slug ?? $p->slug,
                'price' => $p->recommendation_price,
                'image' => $p->image_url ?? $p->image,
                'image_variants' => $p->imageVariantUrls(),
                'score' => $scores->has($p->id) ? (float) $scores->get($p->id) : null,
            ]);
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
     * Cold-start personalization: bestsellers in recently-viewed categories,
     * else tenant trending.
     */
    protected function personalizedColdStart(int $userId, int $tenantId, int $limit, int $buffer): Collection
    {
        // Recently-viewed categories.
        $rvKey = $this->recentlyViewedKey($tenantId, $userId, null);
        $recentProductIds = collect($this->recentlyViewedIds($rvKey, $buffer))
            ->map(fn ($v) => (int) $v);

        $categoryIds = $this->catalog->categoryIds($tenantId, $recentProductIds);

        if ($categoryIds->isNotEmpty()) {
            $scores = $this->rankingRepository->bestsellers($tenantId, $categoryIds->all(), $buffer);
            if ($scores->isNotEmpty()) {
                return $this->eligibleProducts($scores, $tenantId, RecommendationExclusionScope::PERSONALIZED, $limit);
            }
        }

        // Final fallback: tenant trending.
        return $this->eligibleProducts($this->trendingScores($tenantId, $buffer), $tenantId, RecommendationExclusionScope::PERSONALIZED, $limit);
    }
}
