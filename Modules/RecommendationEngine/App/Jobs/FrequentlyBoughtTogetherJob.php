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
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\RecommendationEngine\App\Enums\ProductRelationType;

/**
 * US4 — nightly, per-tenant frequently-bought-together computation.
 *
 * Mines product co-occurrence from order_items joined to confirmed/paid
 * orders (status in the configured confirmed-set AND payment_status='paid'),
 * scoped to one tenant, then replaces the tenant's `type = FREQUENTLY_BOUGHT`
 * rows wholesale with the new top-N. CURATED/SIMILAR rows untouched.
 *
 * Reads order_items.variant_id/quantity/product_id exactly as the schema
 * defines them (research.md R1 / data-model.md).
 */
final class FrequentlyBoughtTogetherJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAwareJob;

    public function __construct(public readonly int $tenantId)
    {
        $this->onQueue((string) config('recommendationengine.recommendations.queues.fbt', 'maintenance'));
    }

    public function handle(): void
    {
        $statuses = (array) config('recommendationengine.recommendations.fbt.order_statuses', ['confirmed', 'processing', 'shipped', 'delivered']);
        $paymentStatus = (string) config('recommendationengine.recommendations.fbt.payment_status', 'paid');
        $minCo = (int) config('recommendationengine.recommendations.fbt.min_co_occurrence', 1);
        $topN = (int) config('recommendationengine.recommendations.limits.frequently_bought', 5);
        $buffer = max($topN * 3, 15);

        // Order ids that count as confirmed purchases in this tenant.
        $orderIds = DB::table('orders')
            ->where('tenant_id', $this->tenantId)
            ->whereIn('status', array_map(static fn ($status) => OrderStatusCode::tryFromWire($status)?->value ?? 0, $statuses))
            ->where('payment_status', PaymentStatusCode::tryFromWire($paymentStatus)?->value ?? 0)
            ->pluck('id');

        if ($orderIds->isEmpty()) {
            $this->replaceFbtRows($this->tenantId, collect());

            return;
        }

        // product_id => [order_id, ...] for products in those orders.
        $productOrders = DB::table('order_items')
            ->whereIn('order_id', $orderIds)
            ->where('tenant_id', $this->tenantId)
            ->whereNotNull('product_id')
            ->get(['product_id', 'order_id'])
            ->groupBy('product_id')
            ->map(fn ($rows) => $rows->pluck('order_id')->unique()->all());

        $productIds = $productOrders->keys()->all();
        $rows = collect();

        foreach ($productIds as $a) {
            $scores = collect();
            $ordersA = $productOrders[$a];

            foreach ($productIds as $b) {
                if ($a === $b) {
                    continue;
                }
                $co = count(array_intersect($ordersA, $productOrders[$b]));
                if ($co >= $minCo) {
                    $scores->put((int) $b, (float) $co);
                }
            }

            foreach ($scores->sortDesc()->take($buffer) as $b => $score) {
                $rows->push([
                    'tenant_id' => $this->tenantId,
                    'product_id' => (int) $a,
                    'related_product_id' => (int) $b,
                    'type' => ProductRelationType::FREQUENTLY_BOUGHT->value,
                    'score' => (float) $score,
                    'sort_order' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        $this->replaceFbtRows($this->tenantId, $rows);
    }

    protected function replaceFbtRows(int $tenantId, Collection $rows): void
    {
        DB::transaction(function () use ($tenantId, $rows): void {
            DB::table('product_relations')
                ->where('tenant_id', $tenantId)
                ->where('type', ProductRelationType::FREQUENTLY_BOUGHT->value)
                ->delete();

            if ($rows->isNotEmpty()) {
                foreach ($rows->chunk(500) as $chunk) {
                    DB::table('product_relations')->insert($chunk->all());
                }
            }
            app(ReferenceDataCache::class)->invalidate('recommendations', $tenantId);
        });
    }
}
