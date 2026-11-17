<?php

declare(strict_types=1);

namespace Modules\Dashboard\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Dashboard\App\Repositories\DashboardRepository;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Payment\App\Models\Payment;
use Modules\User\App\Models\User;
use Tests\TestCase;

/**
 * `tenantSummary()` is the one dashboard aggregate assembled from raw queries
 * rather than sliced out of a metric array, so its SQL is what needs covering:
 * six query groups, each of which must stay inside the acting store.
 *
 * The tenant-isolation assertions are the important ones. A dashboard that
 * leaks another store's revenue is worse than a dashboard with no chart.
 */
class DashboardTenantSummaryTest extends TestCase
{
    use RefreshDatabase;

    private const STORE = 7;

    private const OTHER_STORE = 8;

    public function test_metrics_cover_the_acting_store_only(): void
    {
        $this->paidOrder(self::STORE, '120.00');
        $this->paidOrder(self::STORE, '80.00');
        $this->paidOrder(self::OTHER_STORE, '999.00');

        $metrics = $this->summary()['metrics'];

        $this->assertSame('200.00', $metrics['revenue']);
        $this->assertSame(2, $metrics['orders']);
        $this->assertSame(2, $metrics['paid_orders']);
    }

    /** Money is a string end to end, and the average is divided with bcmath. */
    public function test_average_order_value_is_a_two_decimal_string(): void
    {
        $this->paidOrder(self::STORE, '100.00');
        $this->paidOrder(self::STORE, '50.00');
        $this->paidOrder(self::STORE, '25.00');

        $metrics = $this->summary()['metrics'];

        $this->assertSame('58.33', $metrics['aov']);
        $this->assertIsString($metrics['revenue']);
    }

    /** No orders is "nothing sold", not a division by zero. */
    public function test_average_order_value_of_an_idle_store_is_zero(): void
    {
        $this->assertSame('0.00', $this->summary()['metrics']['aov']);
    }

    public function test_revenue_series_is_gap_filled_across_the_whole_period(): void
    {
        $this->paidOrder(self::STORE, '60.00', now()->subDays(2));

        $series = $this->summary('7d')['revenue_series'];

        // Eight daily buckets: the seven days back plus today.
        $this->assertCount(8, $series);
        $this->assertSame(
            array_map(static fn (array $point): string => $point['bucket'], $series),
            collect($series)->pluck('bucket')->sort()->values()->all(),
            'buckets must come out in chronological order',
        );

        $paid = collect($series)->firstWhere('bucket', now()->subDays(2)->format('Y-m-d'));
        $this->assertSame('60.00', $paid['revenue']);

        $quiet = collect($series)->firstWhere('bucket', now()->subDays(5)->format('Y-m-d'));
        $this->assertSame('0.00', $quiet['revenue'], 'a day with no payment is 0.00, not absent');
        $this->assertSame(0, $quiet['orders']);
    }

    /** `today` is the one period a daily bucket would flatten into one bar. */
    public function test_today_is_bucketed_hourly(): void
    {
        $series = $this->summary('today')['revenue_series'];

        // Midnight through the current hour, inclusive - the series stops at
        // now rather than padding the rest of the day with zeros.
        $this->assertCount(now()->hour + 1, $series);
        $this->assertSame(now()->startOfDay()->format('Y-m-d H:00'), $series[0]['bucket']);
        $this->assertSame(now()->format('Y-m-d H:00'), end($series)['bucket']);
    }

    public function test_revenue_series_ignores_another_stores_payments(): void
    {
        $this->paidOrder(self::OTHER_STORE, '500.00');

        $total = array_sum(array_map(
            static fn (array $point): string => $point['revenue'],
            $this->summary('7d')['revenue_series'],
        ));

        $this->assertSame(0.0, (float) $total);
    }

    public function test_order_status_breakdown_counts_the_periods_orders_heaviest_first(): void
    {
        Order::factory()->count(3)->create(['tenant_id' => self::STORE, 'status' => 'pending']);
        Order::factory()->create(['tenant_id' => self::STORE, 'status' => 'delivered']);
        Order::factory()->create(['tenant_id' => self::OTHER_STORE, 'status' => 'pending']);

        $breakdown = $this->summary()['order_status'];

        $this->assertSame([
            ['status' => 'pending', 'count' => 3],
            ['status' => 'delivered', 'count' => 1],
        ], $breakdown);
    }

    public function test_top_products_rank_by_units_and_exclude_cancelled_orders(): void
    {
        $sold = Order::factory()->create(['tenant_id' => self::STORE, 'status' => 'delivered']);
        $this->item($sold, 'Blue mug', 9, '90.00');
        $this->item($sold, 'Red mug', 2, '30.00');

        $cancelled = Order::factory()->create(['tenant_id' => self::STORE, 'status' => 'cancelled']);
        $this->item($cancelled, 'Ghost mug', 99, '990.00');

        $top = $this->summary()['top_products'];

        $this->assertSame(['Blue mug', 'Red mug'], array_column($top, 'name'));
        $this->assertSame(9, $top[0]['quantity']);
        $this->assertSame('90.00', $top[0]['revenue']);
    }

    public function test_recent_orders_are_newest_first_and_scoped_to_the_store(): void
    {
        $first = Order::factory()->create(['tenant_id' => self::STORE]);
        $second = Order::factory()->create(['tenant_id' => self::STORE]);
        Order::factory()->create(['tenant_id' => self::OTHER_STORE]);

        $recent = $this->summary()['recent_orders'];

        $this->assertSame([$second->id, $first->id], array_column($recent, 'id'));
        $this->assertIsString($recent[0]['grand_total']);
    }

    public function test_low_stock_items_list_the_scarcest_first(): void
    {
        $this->variant(51, productId: 11, sku: 'SKU-A');
        $this->variant(52, productId: 12, sku: 'SKU-B');
        $this->balance(self::STORE, variantId: 51, onHand: 4, threshold: 10);
        $this->balance(self::STORE, variantId: 52, onHand: 1, threshold: 10);
        $this->variant(53, productId: 13, sku: 'SKU-C');
        $this->balance(self::OTHER_STORE, variantId: 53, onHand: 0, threshold: 10);

        $items = $this->summary()['low_stock_items'];

        $this->assertSame(['SKU-B', 'SKU-A'], array_column($items, 'sku'));
        $this->assertSame(1, $items[0]['available']);
        $this->assertSame(10, $items[0]['threshold']);
    }

    /** Stock at or above its threshold is not a warning. */
    public function test_healthy_stock_is_not_reported_as_low(): void
    {
        $this->variant(61, productId: 21, sku: 'SKU-OK');
        $this->balance(self::STORE, variantId: 61, onHand: 50, threshold: 10);

        $this->assertSame([], $this->summary()['low_stock_items']);
    }

    public function test_new_customers_follow_the_period_and_the_store(): void
    {
        $this->customer(self::STORE, 'Recent', now()->subDay());
        $this->customer(self::STORE, 'Ancient', now()->subDays(90));
        $this->customer(self::OTHER_STORE, 'Elsewhere', now()->subDay());

        $metrics = $this->summary('7d')['metrics'];

        $this->assertSame(1, $metrics['new_customers']);
        $this->assertSame(2, $metrics['customers'], 'the lifetime count is still store-scoped');
    }

    private function summary(string $period = 'today'): array
    {
        return app(DashboardRepository::class)->tenantSummary(self::STORE, $period);
    }

    /** An order with a matching paid payment, which is what revenue counts. */
    private function paidOrder(int $tenantId, string $amount, $at = null): Order
    {
        $at ??= now();

        $order = Order::factory()->create([
            'tenant_id' => $tenantId,
            'status' => 'delivered',
            'payment_status' => 'paid',
            'grand_total' => $amount,
            'created_at' => $at,
        ]);

        Payment::factory()->create([
            'tenant_id' => $tenantId,
            'order_id' => $order->id,
            'status' => 'paid',
            'amount' => $amount,
            'paid_at' => $at,
        ]);

        return $order;
    }

    private function item(Order $order, string $name, int $quantity, string $lineTotal): void
    {
        OrderItem::factory()->create([
            'order_id' => $order->id,
            'tenant_id' => $order->tenant_id,
            'product_id' => crc32($name) % 1000,
            'product_name' => $name,
            'sku' => 'SKU-'.$name,
            'quantity' => $quantity,
            'line_total' => $lineTotal,
        ]);
    }

    private function variant(int $id, int $productId, string $sku): void
    {
        DB::table('product_variants')->insert([
            'id' => $id,
            'product_id' => $productId,
            'tenant_id' => self::STORE,
            'sku' => $sku,
            'price' => '10.00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function balance(int $tenantId, int $variantId, int $onHand, int $threshold): void
    {
        DB::table('inventory_balances')->insert([
            'tenant_id' => $tenantId,
            'variant_id' => $variantId,
            'location_id' => 1,
            'on_hand' => $onHand,
            'reserved' => 0,
            'low_stock_threshold' => $threshold,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function customer(int $tenantId, string $username, $createdAt): void
    {
        User::factory()->create([
            'tenant_id' => $tenantId,
            'username' => $username,
            'name' => $username,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }
}
