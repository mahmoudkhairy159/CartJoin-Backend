<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Core\App\Services\ReferenceDataCache;
use Modules\RecommendationEngine\App\Enums\ProductRelationType;

/**
 * US1 — nightly, per-tenant content-similarity computation.
 *
 * Scores product pairs by shared categories (primary weighted highest) plus
 * shared attribute_values reached through product_variant_attributes, then
 * replaces the tenant's `type = SIMILAR` rows wholesale with the new top-N.
 * Curated (CURATED) rows are never touched — those are managed by tenant
 * action. Dispatched per tenant; runs on the `maintenance` queue.
 */
final class RelatedProductsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAwareJob;

    public function __construct(public readonly int $tenantId)
    {
        $this->onQueue((string) config('recommendationengine.recommendations.queues.related', 'maintenance'));
    }

    public function handle(): void
    {
        $primaryWeight = (float) config('recommendationengine.recommendations.related.primary_category_weight', 10.0);
        $sharedCatWeight = (float) config('recommendationengine.recommendations.related.shared_category_weight', 5.0);
        $attrWeight = (float) config('recommendationengine.recommendations.related.shared_attribute_value_weight', 1.0);
        $topN = (int) config('recommendationengine.recommendations.limits.related', 8);
        $buffer = max($topN * 3, 24);

        $productIds = DB::table('products')
            ->where('tenant_id', $this->tenantId)
            ->pluck('id');

        if ($productIds->count() < 2) {
            // Too few products for meaningful similarity — clear any stale rows.
            $this->replaceSimilarRows($this->tenantId, collect());

            return;
        }

        // Map product => [category_id => is_primary] and product => attribute_value ids.
        $categoryMap = $this->categoryMap($this->tenantId);
        $attributeMap = $this->attributeValueMap($this->tenantId);

        $rows = collect();

        foreach ($productIds as $a) {
            $scores = collect();

            foreach ($productIds as $b) {
                if ($a === $b) {
                    continue;
                }

                $score = $this->pairScore(
                    (int) $a,
                    (int) $b,
                    $categoryMap,
                    $attributeMap,
                    $primaryWeight,
                    $sharedCatWeight,
                    $attrWeight,
                );

                if ($score > 0) {
                    $scores->put((int) $b, $score);
                }
            }

            foreach ($scores->sortDesc()->take($buffer) as $b => $score) {
                $rows->push([
                    'tenant_id' => $this->tenantId,
                    'product_id' => (int) $a,
                    'related_product_id' => (int) $b,
                    'type' => ProductRelationType::SIMILAR->value,
                    'score' => (float) $score,
                    'sort_order' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        $this->replaceSimilarRows($this->tenantId, $rows);
    }

    /**
     * product_id => [ category_id => is_primary(bool) ].
     */
    protected function categoryMap(int $tenantId): Collection
    {
        return DB::table('products as p')
            ->join('product_category as pc', 'pc.product_id', '=', 'p.id')
            ->where('p.tenant_id', $tenantId)
            ->get(['p.id as product_id', 'pc.category_id', 'pc.is_primary'])
            ->groupBy('product_id')
            ->map(fn ($rows) => $rows->mapWithKeys(fn ($r) => [(int) $r->category_id => (bool) $r->is_primary]));
    }

    /**
     * product_id => Collection<int, attribute_value_id>.
     */
    protected function attributeValueMap(int $tenantId): Collection
    {
        return DB::table('products as p')
            ->join('product_variants as pv', 'pv.product_id', '=', 'p.id')
            ->join('product_variant_attributes as pva', 'pva.variant_id', '=', 'pv.id')
            ->where('p.tenant_id', $tenantId)
            ->pluck('pva.attribute_value_id', 'p.id') // simplified: one value per product
            ->groupBy(fn ($value, $productId) => $productId);
    }

    protected function pairScore(
        int $a,
        int $b,
        Collection $categoryMap,
        Collection $attributeMap,
        float $primaryWeight,
        float $sharedCatWeight,
        float $attrWeight,
    ): float {
        $score = 0.0;

        $catsA = $categoryMap->get($a, collect());
        $catsB = $categoryMap->get($b, collect());

        foreach ($catsA as $catId => $isPrimaryA) {
            if ($catsB->has($catId)) {
                $isPrimaryB = (bool) $catsB->get($catId);
                $score += ($isPrimaryA && $isPrimaryB) ? $primaryWeight : $sharedCatWeight;
            }
        }

        $attrsA = $attributeMap->get($a, collect());
        $attrsB = $attributeMap->get($b, collect());
        $score += $attrsA->intersect($attrsB)->count() * $attrWeight;

        return $score;
    }

    /**
     * Atomically replace this tenant's SIMILAR rows. CURATED rows untouched.
     */
    protected function replaceSimilarRows(int $tenantId, Collection $rows): void
    {
        DB::transaction(function () use ($tenantId, $rows): void {
            DB::table('product_relations')
                ->where('tenant_id', $tenantId)
                ->where('type', ProductRelationType::SIMILAR->value)
                ->delete();

            if ($rows->isNotEmpty()) {
                // Chunk to stay within bind-parameter limits on large catalogs.
                foreach ($rows->chunk(500) as $chunk) {
                    DB::table('product_relations')->insert($chunk->all());
                }
            }
            app(ReferenceDataCache::class)->invalidate('recommendations', $tenantId);
        });
    }
}
