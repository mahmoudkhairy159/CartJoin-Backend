<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Services;

use Illuminate\Support\Collection;
use Modules\RecommendationEngine\App\Contracts\RecommendationCatalogRepositoryInterface;
use Modules\RecommendationEngine\App\Contracts\RecommendationExclusionRepositoryInterface;
use Modules\RecommendationEngine\App\Contracts\StockResolverInterface;
use Modules\RecommendationEngine\App\Enums\RecommendationExclusionScope;

/**
 * REQ-070-001 — the central correctness core.
 *
 * Every served candidate set (whether from a nightly-computed
 * product_relations/recommendation_rankings row, a tenant-curated pin, or a
 * Redis recently-viewed entry) is re-validated here against LIVE state on
 * each serve. A nightly job's snapshot can go stale within the day; this
 * guarantees a product that sold out, was unpublished, or whose vendor was
 * suspended after the job ran never appears in a served response.
 *
 * The four checks, in order (cheapest first):
 *   1. Product::published (status ACTIVE + published_at past + active variant price>0)
 *   2. vendor approved in this tenant (vendors.is_active=1 AND tenant_vendors.status=APPROVED)
 *   3. not in recommendation_exclusions for the relevant scope (or ALL)
 *   4. in stock at the checkout location, or backorderable via a stock resolver
 *
 * Caching stores candidate ids; this checker runs on cache hits too, so
 * correctness never depends on cache freshness.
 */
class RecommendationEligibilityChecker
{
    public function __construct(
        private readonly RecommendationCatalogRepositoryInterface $catalog,
        private readonly RecommendationExclusionRepositoryInterface $exclusions,
        private readonly ?StockResolverInterface $stockResolver = null,
    ) {}

    /**
     * Filter a candidate product-id collection down to the live-eligible
     * subset for the given tenant and recommendation scope.
     *
     * @param  Collection<int, int|numeric-string>  $candidateProductIds
     * @return Collection<int, int> eligible product ids (preserving input order)
     */
    public function filter(
        Collection $candidateProductIds,
        int $tenantId,
        RecommendationExclusionScope $scope,
    ): Collection {
        $ids = $candidateProductIds
            ->map(fn ($v) => (int) $v)
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return collect();
        }

        // 1. Publishability — reuse the producer's own compound scope so the
        //    engine never drifts from the catalog's definition of "visible"
        //    (Principle II). Reads: status=ACTIVE AND published_at<=now AND
        //    an active variant with price>0.
        $publishableIds = $this->catalog->publishableIds($ids, $tenantId);

        if ($publishableIds->isEmpty()) {
            return collect();
        }

        // 2. Two-layer vendor gating: vendors.is_active=1 AND a
        //    tenant_vendors row for (tenant, vendor) with status=APPROVED.
        //    Vendor-less products (tenants selling their own catalog) pass.
        $vendorApprovedIds = $this->catalog->vendorApprovedIds($publishableIds, $tenantId);

        // 3. Exclusions — scope-specific OR ALL overrides everything.
        $excluded = $this->exclusions->excludedIds($tenantId, $vendorApprovedIds, $scope);
        $allowedIds = $vendorApprovedIds->diff($excluded)->values();

        // 4. A bound resolver can add backorder support. Otherwise, reuse
        //    the catalog's default checkout-location stock predicate.
        if ($this->stockResolver !== null) {
            $allowedIds = $allowedIds
                ->filter(fn (int $id) => $this->isStockAvailable($id, $tenantId))
                ->values();
        } elseif ($allowedIds->isNotEmpty()) {
            $allowedIds = $this->catalog->stockedIds($allowedIds, $tenantId);
        }

        // Preserve the original candidate ordering (highest-score-first).
        return $ids->intersect($allowedIds->all())->values();
    }

    /**
     * In-stock or backorder-enabled when a custom resolver is bound.
     */
    protected function isStockAvailable(int $productId, int $tenantId): bool
    {
        if ($this->stockResolver === null) {
            return true;
        }

        if ($this->stockResolver->allowsBackorder($productId, $tenantId)) {
            return true;
        }

        $qty = $this->stockResolver->availableQuantity($productId, $tenantId);

        return $qty !== null && $qty > 0;
    }
}
