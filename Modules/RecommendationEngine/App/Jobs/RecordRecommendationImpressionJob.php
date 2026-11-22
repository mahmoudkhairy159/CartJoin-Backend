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
use Illuminate\Support\Str;
use Modules\Product\App\Models\Product;
use Modules\RecommendationEngine\App\Enums\RecommendationRail;

/**
 * REQ-070-010 — non-blocking telemetry writer.
 *
 * Dispatched (never awaited) from RecommendationService::recordImpression()
 * by the public track beacon. Upserts a single recommendation_metrics row
 * per (tenant, rail, product, day). The serve path performs NO synchronous
 * metrics write, so a browse request's latency never depends on this job.
 *
 * A receipt and the counter increment commit in the same transaction.
 */
final class RecordRecommendationImpressionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAwareJob;

    public ?string $eventId = null;

    public ?string $day = null;

    public function __construct(
        public readonly int $productId,
        public readonly int $tenantId,
        public readonly RecommendationRail $rail,
        public readonly string $event = 'impression',
    ) {
        $this->eventId = (string) Str::uuid();
        $this->day = today()->toDateString();
        $this->onQueue((string) config('recommendationengine.recommendations.queues.metrics', 'default'));
    }

    public static function receiptCutoff(): string
    {
        return today()->subDays(7)->toDateString();
    }

    public function handle(): void
    {
        $day = $this->day ?? today()->toDateString();
        if ($day < self::receiptCutoff() || ! in_array($this->event, ['click', 'impression'], true)
            || ! Product::query()->where('tenant_id', $this->tenantId)->whereKey($this->productId)->exists()) {
            return;
        }

        $eventId = $this->eventId ?? $this->job?->uuid() ?? (string) Str::uuid();
        $column = $this->event === 'click' ? 'clicks' : 'impressions';
        $key = ['tenant_id' => $this->tenantId, 'rail' => $this->rail->value, 'product_id' => $this->productId, 'day' => $day];

        DB::transaction(function () use ($eventId, $day, $key, $column): void {
            if (! DB::table('recommendation_metric_receipts')->insertOrIgnore(['tenant_id' => $this->tenantId, 'event_id' => $eventId, 'day' => $day])) {
                return;
            }

            $now = now();
            DB::table('recommendation_metrics')->insertOrIgnore($key + ['impressions' => 0, 'clicks' => 0, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('recommendation_metrics')->where($key)->increment($column, 1, ['updated_at' => $now]);
        }, 3);
    }
}
