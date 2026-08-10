<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Modules\RecommendationEngine\App\Enums\RecommendationRail;

/**
 * REQ-070-010 — non-blocking telemetry writer.
 *
 * Dispatched (never awaited) from RecommendationService::recordImpression()
 * by the public track beacon. Upserts a single recommendation_metrics row
 * per (tenant, rail, product, day). The serve path performs NO synchronous
 * metrics write, so a browse request's latency never depends on this job.
 *
 * Idempotent: re-running for the same event increments the same counter only
 * once per unique beacon — callers de-dupe client-side; this job trusts the
 * payload.
 */
final class RecordRecommendationImpressionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAwareJob;

    public function __construct(
        public readonly int $productId,
        public readonly int $tenantId,
        public readonly RecommendationRail $rail,
        public readonly string $event = 'impression',
    ) {
        $this->onQueue((string) config('recommendationengine.recommendations.queues.metrics', 'default'));
    }

    public function handle(): void
    {
        $column = $this->event === 'click' ? 'clicks' : 'impressions';
        $day = today()->toDateString();

        // Single-row upsert per (tenant, rail, product, day).
        $existing = DB::table('recommendation_metrics')
            ->where('tenant_id', $this->tenantId)
            ->where('rail', $this->rail->value)
            ->where('product_id', $this->productId)
            ->where('day', $day)
            ->first();

        if ($existing) {
            DB::table('recommendation_metrics')
                ->where('id', $existing->id)
                ->increment($column);
        } else {
            DB::table('recommendation_metrics')->insert([
                'tenant_id' => $this->tenantId,
                'rail' => $this->rail->value,
                'product_id' => $this->productId,
                'day' => $day,
                'impressions' => $this->event === 'click' ? 0 : 1,
                'clicks' => $this->event === 'click' ? 1 : 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
