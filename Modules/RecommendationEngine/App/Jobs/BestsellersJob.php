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
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\RecommendationEngine\App\Enums\RecommendationRail;

/**
 * US6 — nightly, per-tenant, per-category bestseller computation.
 *
 * Sums sales volume from order_items over a rolling window per category, then
 * replaces the tenant's BESTSELLER ranking rows (scope_key = category_id)
 * wholesale. Feeds the cold-start fallback for personalized/related rails.
 */
final class BestsellersJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAwareJob;

    public function __construct(public readonly int $tenantId)
    {
        $this->onQueue((string) config('recommendationengine.recommendations.queues.bestseller', 'maintenance'));
    }

    public function handle(): void
    {
        $windowDays = (int) config('recommendationengine.recommendations.windows.bestseller', 30);
        $since = now()->subDays($windowDays)->toDateString();
        $topN = max((int) config('recommendationengine.recommendations.limits.bestseller', 10) * 3, 30);

        // volume per (product, category) over the window
        $rows = DB::table('order_items as oi')
            ->join('orders as o', 'o.id', '=', 'oi.order_id')
            ->join('product_category as pc', 'pc.product_id', '=', 'oi.product_id')
            ->where('o.tenant_id', $this->tenantId)
            ->where('oi.tenant_id', $this->tenantId)
            ->where('o.status', '!=', OrderStatusCode::CANCELLED->value)
            ->where('o.created_at', '>=', $since)
            ->whereNotNull('oi.product_id')
            ->select('pc.category_id', 'oi.product_id', DB::raw('SUM(oi.quantity) as qty'))
            ->groupBy('pc.category_id', 'oi.product_id')
            ->get();

        if ($rows->isEmpty()) {
            $this->replaceRankingRows($this->tenantId, collect());

            return;
        }

        $rankingRows = collect();
        foreach ($rows->groupBy('category_id') as $categoryId => $categoryRows) {
            $rank = 0;
            foreach ($categoryRows->sortByDesc('qty')->take($topN) as $r) {
                $rank++;
                $rankingRows->push([
                    'tenant_id' => $this->tenantId,
                    'rail' => RecommendationRail::BESTSELLER->value,
                    'scope_key' => (string) $categoryId,
                    'product_id' => (int) $r->product_id,
                    'score' => (float) $r->qty,
                    'rank' => $rank,
                    'generated_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        $this->replaceRankingRows($this->tenantId, $rankingRows);
    }

    protected function replaceRankingRows(int $tenantId, Collection $rows): void
    {
        DB::transaction(function () use ($tenantId, $rows): void {
            DB::table('recommendation_rankings')
                ->where('tenant_id', $tenantId)
                ->where('rail', RecommendationRail::BESTSELLER->value)
                ->delete();

            if ($rows->isNotEmpty()) {
                foreach ($rows->chunk(500) as $chunk) {
                    DB::table('recommendation_rankings')->insert($chunk->all());
                }
            }
            app(ReferenceDataCache::class)->invalidate('recommendations', $tenantId);
        });
    }
}
