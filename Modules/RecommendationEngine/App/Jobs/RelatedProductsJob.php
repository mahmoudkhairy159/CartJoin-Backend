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
use Modules\Product\App\Enums\ProductStatus;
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
            ->where('status', ProductStatus::ACTIVE->value)->where('published_at', '<=', now())
            ->pluck('id');

        if ($productIds->count() < 2) {
            // Too few products for meaningful similarity — clear any stale rows.
            $this->replaceSimilarRows($this->tenantId, collect());

            return;
        }

        $categories = $this->categoryRows($this->tenantId);
        $categoriesByProduct = $categories->groupBy('product_id');
        $productsByCategory = $categories->groupBy('category_id');
        $attributes = $this->attributeValueRows($this->tenantId);
        $attributesByProduct = $attributes->groupBy('product_id');
        $productsByAttribute = $attributes->groupBy('attribute_value_id');

        $rows = collect();

        foreach ($productIds as $productId) {
            $scores = [];
            foreach ($categoriesByProduct->get($productId, []) as $category) {
                foreach ($productsByCategory->get($category->category_id, []) as $match) {
                    $weight = $category->is_primary && $match->is_primary ? $primaryWeight : $sharedCatWeight;
                    $scores[$match->product_id] = ($scores[$match->product_id] ?? 0) + $weight;
                }
            }
            foreach ($attributesByProduct->get($productId, []) as $attribute) {
                foreach ($productsByAttribute->get($attribute->attribute_value_id, []) as $match) {
                    $scores[$match->product_id] = ($scores[$match->product_id] ?? 0) + $attrWeight;
                }
            }
            unset($scores[$productId]);
            ksort($scores);
            arsort($scores);

            foreach (array_slice($scores, 0, $buffer, true) as $relatedProductId => $score) {
                if ($score <= 0) {
                    break;
                }

                $rows->push([
                    'tenant_id' => $this->tenantId,
                    'product_id' => (int) $productId,
                    'related_product_id' => (int) $relatedProductId,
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

    private function categoryRows(int $tenantId): Collection
    {
        return DB::table('products as p')
            ->join('product_category as pc', 'pc.product_id', '=', 'p.id')
            ->where('p.tenant_id', $tenantId)
            ->where('p.status', ProductStatus::ACTIVE->value)->where('p.published_at', '<=', now())
            ->get(['p.id as product_id', 'pc.category_id', 'pc.is_primary']);
    }

    private function attributeValueRows(int $tenantId): Collection
    {
        return DB::table('products as p')
            ->join('product_variants as pv', 'pv.product_id', '=', 'p.id')
            ->join('product_variant_attributes as pva', 'pva.variant_id', '=', 'pv.id')
            ->where('p.tenant_id', $tenantId)
            ->where('pv.tenant_id', $tenantId)
            ->where('p.status', ProductStatus::ACTIVE->value)->where('p.published_at', '<=', now())
            ->distinct()->get(['p.id as product_id', 'pva.attribute_value_id']);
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
