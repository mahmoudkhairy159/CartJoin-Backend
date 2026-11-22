<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Carbon\Carbon;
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
 * US5 — nightly, per-tenant trending (sales velocity) computation.
 *
 * Scores products by recency-weighted sales volume from order_items over a
 * rolling window (recent sales weighted higher via a decay factor), then
 * replaces the tenant's TRENDING ranking rows (scope_key null) wholesale.
 */
final class TrendingJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAwareJob;

    public function __construct(public readonly int $tenantId)
    {
        $this->onQueue((string) config('recommendationengine.recommendations.queues.trending', 'maintenance'));
    }

    public function handle(): void
    {
        $windowDays = (int) config('recommendationengine.recommendations.windows.trending', 14);
        $decay = (float) config('recommendationengine.recommendations.trending.decay', 0.85);
        $topN = max((int) config('recommendationengine.recommendations.limits.trending', 10) * 3, 30);

        $since = now()->subDays($windowDays)->toDateString();

        // Sum quantity per product per day, decayed by age of day.
        $rows = DB::table('order_items as oi')
            ->join('orders as o', 'o.id', '=', 'oi.order_id')
            ->where('o.tenant_id', $this->tenantId)
            ->where('oi.tenant_id', $this->tenantId)
            ->where('o.status', '!=', OrderStatusCode::CANCELLED->value)
            ->where('o.created_at', '>=', $since)
            ->whereNotNull('oi.product_id')
            ->select(
                'oi.product_id',
                DB::raw('DATE(o.created_at) as day'),
                DB::raw('SUM(oi.quantity) as qty'),
            )
            ->groupBy('oi.product_id', 'day')
            ->get();

        if ($rows->isEmpty()) {
            $this->replaceRankingRows($this->tenantId, collect());

            return;
        }

        // Velocity: weight each day's quantity by decay^(days ago).
        $today = today();
        $scores = $rows->groupBy('product_id')->map(function (Collection $dayRows) use ($decay, $today) {
            return $dayRows->sum(function ($r) use ($decay, $today) {
                $age = max(0, (int) Carbon::parse($r->day)->diffInDays($today));

                return (float) $r->qty * pow($decay, $age);
            });
        })->sortDesc()->take($topN);

        $rank = 0;
        $rankingRows = $scores->map(function (float $score, $productId) use (&$rank) {
            $rank++;

            return [
                'tenant_id' => $this->tenantId,
                'rail' => RecommendationRail::TRENDING->value,
                'scope_key' => null,
                'product_id' => (int) $productId,
                'score' => $score,
                'rank' => $rank,
                'generated_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ];
        })->values();

        $this->replaceRankingRows($this->tenantId, $rankingRows);
    }

    protected function replaceRankingRows(int $tenantId, Collection $rows): void
    {
        DB::transaction(function () use ($tenantId, $rows): void {
            DB::table('recommendation_rankings')
                ->where('tenant_id', $tenantId)
                ->where('rail', RecommendationRail::TRENDING->value)
                ->delete();

            if ($rows->isNotEmpty()) {
                DB::table('recommendation_rankings')->insert($rows->all());
            }
            app(ReferenceDataCache::class)->invalidate('recommendations', $tenantId);
        });
    }
}
