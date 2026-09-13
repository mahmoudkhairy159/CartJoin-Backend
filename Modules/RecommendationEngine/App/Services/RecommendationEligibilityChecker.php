<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Services;

use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Product\App\Models\Product;
use Modules\RecommendationEngine\App\Contracts\StockResolverInterface;
use Modules\RecommendationEngine\App\Enums\RecommendationExclusionScope;
use Modules\Vendor\App\Enums\TenantVendorStatus;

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
 *   4. in-stock unless backorder-enabled (via the optional StockResolverInterface)
 *
 * Caching stores candidate ids; this checker runs on cache hits too, so
 * correctness never depends on cache freshness.
 */
class RecommendationEligibilityChecker
{
    protected ?StockResolverInterface $stockResolver = null;

    public function __construct()
    {
        // Optional port — skipped silently when Inventory does not bind it
        // (research.md R7). Resolved lazily so a missing binding can't crash
        // the whole serve path.
        try {
            $this->stockResolver = app(StockResolverInterface::class);
        } catch (BindingResolutionException) {
            $this->stockResolver = null;
        }
    }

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
        $publishableIds = $this->publishableIds($ids, $tenantId);

        if ($publishableIds->isEmpty()) {
            return collect();
        }

        // 2. Two-layer vendor gating: vendors.is_active=1 AND a
        //    tenant_vendors row for (tenant, vendor) with status=APPROVED.
        //    Vendor-less products (tenants selling their own catalog) pass.
        $vendorApprovedIds = $this->vendorApprovedIds($publishableIds, $tenantId);

        // 3. Exclusions — scope-specific OR ALL overrides everything.
        $allowedIds = $this->withoutExcluded($vendorApprovedIds, $tenantId, $scope);

        // 4. Stock — only when the optional resolver is bound; otherwise
        //    publishability alone governs availability.
        if ($this->stockResolver !== null) {
            $allowedIds = $allowedIds
                ->filter(fn (int $id) => $this->isStockAvailable($id, $tenantId))
                ->values();
        }

        // Preserve the original candidate ordering (highest-score-first).
        return $ids->intersect($allowedIds->all())->values();
    }

    /**
     * Candidate ids that satisfy Product::published in this tenant.
     */
    protected function publishableIds(Collection $ids, int $tenantId): Collection
    {
        return Product::published()
            ->where('tenant_id', $tenantId)
            ->whereIn('id', $ids)
            ->pluck('id');
    }

    /**
     * Two-layer vendor gating (research.md R6).
     *
     * A product passes when it has no vendor (tenant's own catalog), or its
     * vendor is globally active (vendors.is_active=1) AND approved in this
     * tenant (tenant_vendors.status = APPROVED for the (tenant, vendor) pair).
     */
    protected function vendorApprovedIds(Collection $ids, int $tenantId): Collection
    {
        // Products with no vendor are always allowed (tenant's own catalog).
        $rows = DB::table('products as p')
            ->leftJoin('vendors as v', 'v.id', '=', 'p.vendor_id')
            ->leftJoin('tenant_vendors as tv', function ($join) use ($tenantId) {
                $join->on('tv.vendor_id', '=', 'v.id')
                    ->where('tv.tenant_id', '=', $tenantId);
            })
            ->whereIn('p.id', $ids)
            // Qualified: `vendor_id` exists on products, vendors and
            // tenant_vendors, so the bare column made the whole query fail
            // with "ambiguous column name" and every curated recommendation
            // 500'd.
            ->pluck('p.vendor_id', 'p.id'); // [product_id => vendor_id|null]

        return $rows
            ->filter(function ($vendorId) use ($tenantId) {
                // Tenant's own catalog — no vendor gating applies.
                if ($vendorId === null) {
                    return true;
                }

                return DB::table('vendors')
                    ->where('id', $vendorId)
                    ->where('is_active', 1)
                    ->exists()
                    && DB::table('tenant_vendors')
                        ->where('tenant_id', $tenantId)
                        ->where('vendor_id', $vendorId)
                        ->where('status', TenantVendorStatus::APPROVED->value)
                        ->exists();
            })
            ->keys()
            ->map(fn ($k) => (int) $k);
    }

    /**
     * Remove products excluded for this scope (or ALL).
     */
    protected function withoutExcluded(
        Collection $ids,
        int $tenantId,
        RecommendationExclusionScope $scope,
    ): Collection {
        $excluded = DB::table('recommendation_exclusions')
            ->where('tenant_id', $tenantId)
            ->whereIn('scope', [RecommendationExclusionScope::ALL->value, $scope->value])
            ->whereIn('product_id', $ids)
            ->pluck('product_id')
            ->all();

        return $ids->reject(fn (int $id) => in_array($id, $excluded, true))->values();
    }

    /**
     * In-stock OR backorder-enabled, when the optional resolver is bound.
     * Zero stock with no backorder is filtered out (doc Rule).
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

        // Unknown quantity → don't penalize; publishability already passed.
        return $qty === null || $qty > 0;
    }
}
