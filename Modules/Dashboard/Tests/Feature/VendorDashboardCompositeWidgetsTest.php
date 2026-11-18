<?php

declare(strict_types=1);

namespace Modules\Dashboard\Tests\Feature;

use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Order\App\Enums\OrderStatusCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Dashboard\App\Repositories\DashboardRepository;
use Modules\Product\App\Models\Product;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

/**
 * The five composite vendor widgets added for the vendor landing screen
 * (2026-09-21): `sales_trend`, `orders_by_status`, `top_products`,
 * `recent_orders`, `low_stock_items`.
 *
 * Every case asserts the exact payload shape the Angular client is written
 * against AND that a sibling vendor's data in the same tenant never leaks —
 * the whole point of scoping on the frozen `order_items.vendor_id` /
 * `orders.vendor_id` ownership snapshot (AUTH-001).
 */
final class VendorDashboardCompositeWidgetsTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Vendor $vendorA;

    private Vendor $vendorB;

    private int $currencyId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create();
        $this->vendorA = Vendor::factory()->create();
        $this->vendorB = Vendor::factory()->create();
        $this->currencyId = DB::table('currencies')->value('id') ?? DB::table('currencies')->insertGetId([
            'code' => 'USD', 'symbol' => '$', 'exchange_rate' => 1, 'is_active' => 1,
        ]);
    }

    private function repository(): DashboardRepository
    {
        return app(DashboardRepository::class);
    }

    // -----------------------------------------------------------------
    // sales_trend
    // -----------------------------------------------------------------

    public function test_sales_trend_returns_zero_filled_buckets_for_the_vendors_own_paid_lines(): void
    {
        $productA = $this->product($this->vendorA->id);
        $this->paidOrder($this->vendorA->id, [[$productA->id, 2, '50.00']]);

        $trend = $this->repository()->vendorSalesTrend($this->tenant->id, $this->vendorA->id, 'today');

        $this->assertSame('hour', $trend['granularity']);
        $this->assertNotEmpty($trend['points']);
        foreach ($trend['points'] as $point) {
            $this->assertSame(['bucket', 'orders', 'revenue'], array_keys($point));
            $this->assertIsString($point['bucket']);
            $this->assertIsInt($point['orders']);
            $this->assertMatchesRegularExpression('/^-?\d+\.\d{2}$/', $point['revenue']);
        }

        $this->assertSame('50.00', $this->sumRevenue($trend['points']));
        $this->assertSame(1, array_sum(array_column($trend['points'], 'orders')));
    }

    public function test_sales_trend_uses_daily_buckets_for_multi_day_periods(): void
    {
        $this->assertSame('day', $this->repository()->vendorSalesTrend($this->tenant->id, $this->vendorA->id, '7d')['granularity']);
        $this->assertSame('day', $this->repository()->vendorSalesTrend($this->tenant->id, $this->vendorA->id, '30d')['granularity']);
    }

    public function test_sales_trend_never_counts_another_vendors_lines(): void
    {
        $productB = $this->product($this->vendorB->id);
        $this->paidOrder($this->vendorB->id, [[$productB->id, 1, '99.00']]);

        $trend = $this->repository()->vendorSalesTrend($this->tenant->id, $this->vendorA->id, 'today');

        $this->assertSame('0.00', $this->sumRevenue($trend['points']));
        $this->assertSame(0, array_sum(array_column($trend['points'], 'orders')));
    }

    // -----------------------------------------------------------------
    // orders_by_status
    // -----------------------------------------------------------------

    public function test_orders_by_status_groups_the_vendors_own_orders(): void
    {
        $productA = $this->product($this->vendorA->id);
        $this->paidOrder($this->vendorA->id, [[$productA->id, 1, '10.00']], 'pending');
        $this->paidOrder($this->vendorA->id, [[$productA->id, 1, '15.00']], 'pending');
        $this->paidOrder($this->vendorA->id, [[$productA->id, 1, '25.00']], 'delivered');

        $items = $this->repository()->vendorOrdersByStatus($this->tenant->id, $this->vendorA->id, 'today')['items'];

        $this->assertCount(2, $items);
        $this->assertSame(['status', 'count', 'amount'], array_keys($items[0]));
        $byStatus = collect($items)->keyBy('status');
        $this->assertSame(2, $byStatus['pending']['count']);
        $this->assertSame('25.00', $byStatus['pending']['amount']);
        $this->assertSame(1, $byStatus['delivered']['count']);
        $this->assertSame('25.00', $byStatus['delivered']['amount']);
    }

    public function test_orders_by_status_never_counts_another_vendors_orders(): void
    {
        $productB = $this->product($this->vendorB->id);
        $this->paidOrder($this->vendorB->id, [[$productB->id, 1, '77.00']], 'pending');

        $this->assertSame([], $this->repository()->vendorOrdersByStatus($this->tenant->id, $this->vendorA->id, 'today')['items']);
    }

    // -----------------------------------------------------------------
    // top_products
    // -----------------------------------------------------------------

    public function test_top_products_ranks_the_vendors_own_paid_lines_by_revenue(): void
    {
        $cheap = $this->product($this->vendorA->id);
        $rich = $this->product($this->vendorA->id);
        $this->paidOrder($this->vendorA->id, [[$cheap->id, 1, '10.00'], [$rich->id, 3, '90.00']]);

        $items = $this->repository()->vendorTopProducts($this->tenant->id, $this->vendorA->id, 'today')['items'];

        $this->assertCount(2, $items);
        $this->assertSame(['product_id', 'name', 'sku', 'quantity', 'revenue'], array_keys($items[0]));
        $this->assertSame($rich->id, $items[0]['product_id']);
        $this->assertSame(3, $items[0]['quantity']);
        $this->assertSame('90.00', $items[0]['revenue']);
    }

    /** The denormalised snapshot must keep reporting after the product row is gone. */
    public function test_top_products_still_reports_a_deleted_product(): void
    {
        $product = $this->product($this->vendorA->id);
        $this->paidOrder($this->vendorA->id, [[$product->id, 1, '20.00']]);
        DB::table('products')->where('id', $product->id)->delete();

        $items = $this->repository()->vendorTopProducts($this->tenant->id, $this->vendorA->id, 'today')['items'];

        $this->assertCount(1, $items);
        $this->assertSame('20.00', $items[0]['revenue']);
        $this->assertNotNull($items[0]['name']);
    }

    public function test_top_products_never_lists_another_vendors_products(): void
    {
        $productB = $this->product($this->vendorB->id);
        $this->paidOrder($this->vendorB->id, [[$productB->id, 4, '88.00']]);

        $this->assertSame([], $this->repository()->vendorTopProducts($this->tenant->id, $this->vendorA->id, 'today')['items']);
    }

    // -----------------------------------------------------------------
    // recent_orders
    // -----------------------------------------------------------------

    public function test_recent_orders_returns_the_vendors_newest_orders_first(): void
    {
        $product = $this->product($this->vendorA->id);
        $first = $this->paidOrder($this->vendorA->id, [[$product->id, 1, '10.00']]);
        $second = $this->paidOrder($this->vendorA->id, [[$product->id, 1, '20.00']]);

        $items = $this->repository()->vendorRecentOrders($this->tenant->id, $this->vendorA->id, 'today')['items'];

        $this->assertCount(2, $items);
        $this->assertSame(
            ['id', 'order_number', 'status', 'payment_status', 'grand_total', 'customer', 'created_at'],
            array_keys($items[0]),
        );
        $this->assertSame('pending', $items[0]['status']);
        $this->assertSame('paid', $items[0]['payment_status']);
        $this->assertSame($second, $items[0]['id']);
        $this->assertSame($first, $items[1]['id']);
        $this->assertSame('20.00', $items[0]['grand_total']);
    }

    /** It is a "latest" feed, so an order older than the period still shows. */
    public function test_recent_orders_is_not_period_scoped(): void
    {
        $product = $this->product($this->vendorA->id);
        $old = $this->paidOrder($this->vendorA->id, [[$product->id, 1, '10.00']], 'pending', now()->subDays(90));

        $items = $this->repository()->vendorRecentOrders($this->tenant->id, $this->vendorA->id, 'today')['items'];

        $this->assertSame([$old], array_column($items, 'id'));
    }

    public function test_recent_orders_never_lists_another_vendors_orders(): void
    {
        $productB = $this->product($this->vendorB->id);
        $this->paidOrder($this->vendorB->id, [[$productB->id, 1, '10.00']]);

        $this->assertSame([], $this->repository()->vendorRecentOrders($this->tenant->id, $this->vendorA->id, 'today')['items']);
    }

    // -----------------------------------------------------------------
    // low_stock_items
    // -----------------------------------------------------------------

    public function test_low_stock_items_lists_the_worst_first(): void
    {
        $product = $this->product($this->vendorA->id);
        $this->balance($product->id, onHand: 10, reserved: 9, threshold: 5);  // available 1
        $this->balance($product->id, onHand: 6, reserved: 3, threshold: 5);   // available 3
        $this->balance($product->id, onHand: 50, reserved: 0, threshold: 5);  // healthy

        $items = $this->repository()->vendorLowStockItems($this->tenant->id, $this->vendorA->id, 'today')['items'];

        $this->assertCount(2, $items);
        $this->assertSame(
            ['variant_id', 'product_id', 'product_name', 'variant_name', 'sku', 'on_hand', 'reserved', 'available', 'low_stock_threshold'],
            array_keys($items[0]),
        );
        $this->assertSame(1, $items[0]['available']);
        $this->assertSame(3, $items[1]['available']);
        $this->assertSame(5, $items[0]['low_stock_threshold']);
        $this->assertSame($product->id, $items[0]['product_id']);
    }

    public function test_low_stock_items_never_lists_another_vendors_stock(): void
    {
        $productB = $this->product($this->vendorB->id);
        $this->balance($productB->id, onHand: 1, reserved: 0, threshold: 5);

        $this->assertSame([], $this->repository()->vendorLowStockItems($this->tenant->id, $this->vendorA->id, 'today')['items']);
    }

    /** The list must agree with the counter it explains. */
    public function test_low_stock_items_matches_the_low_stock_counter(): void
    {
        $product = $this->product($this->vendorA->id);
        $this->balance($product->id, onHand: 2, reserved: 0, threshold: 5);

        $repository = $this->repository();

        $this->assertSame(
            $repository->vendorMetrics($this->tenant->id, $this->vendorA->id, 'today')['low_stock'],
            count($repository->vendorLowStockItems($this->tenant->id, $this->vendorA->id, 'today')['items']),
        );
    }

    // -----------------------------------------------------------------
    // Fixtures
    // -----------------------------------------------------------------

    private function product(?int $vendorId): Product
    {
        return Product::factory()->create([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $vendorId,
        ]);
    }

    /**
     * One vendor-owned order plus its lines. Both the order and every line
     * carry the frozen `vendor_id` ownership snapshot, exactly as checkout
     * writes them.
     *
     * @param  array<int, array{0: int, 1: int, 2: string}>  $lines  [productId, quantity, lineTotal]
     */
    private function paidOrder(int $vendorId, array $lines, string $status = 'pending', $createdAt = null): int
    {
        $createdAt ??= now();
        $total = array_reduce($lines, static fn (string $carry, array $line): string => bcadd($carry, $line[2], 2), '0.00');

        $orderId = DB::table('orders')->insertGetId([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $vendorId,
            'user_id' => null,
            'order_number' => 'ORD-'.uniqid(),
            'status' => OrderStatusCode::fromWire($status)->value,
            'currency_id' => $this->currencyId,
            'payment_status' => PaymentStatusCode::PAID->value,
            'subtotal' => $total,
            'grand_total' => $total,
            'payable_total' => $total,
            'placed_at' => $createdAt,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);

        foreach ($lines as [$productId, $quantity, $lineTotal]) {
            DB::table('order_items')->insert([
                'order_id' => $orderId,
                'tenant_id' => $this->tenant->id,
                'vendor_id' => $vendorId,
                'product_id' => $productId,
                'variant_id' => null,
                'product_name' => 'Snapshot '.$productId,
                'sku' => 'SNAP-'.$productId,
                'quantity' => $quantity,
                'unit_price' => $lineTotal,
                'line_total' => $lineTotal,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]);
        }

        return $orderId;
    }

    /** A variant of `$productId` with one inventory balance row. */
    private function balance(int $productId, int $onHand, int $reserved, ?int $threshold): void
    {
        $variantId = DB::table('product_variants')->insertGetId([
            'product_id' => $productId,
            'tenant_id' => $this->tenant->id,
            'sku' => 'VAR-'.uniqid(),
            'price' => 5.00,
            'is_active' => 1,
            'sort_order' => 1,
        ]);

        DB::table('inventory_balances')->insert([
            'tenant_id' => $this->tenant->id,
            'variant_id' => $variantId,
            'location_id' => $this->location(),
            'on_hand' => $onHand,
            'reserved' => $reserved,
            'low_stock_threshold' => $threshold,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function location(): int
    {
        return DB::table('inventory_locations')->where('tenant_id', $this->tenant->id)->value('id')
            ?? DB::table('inventory_locations')->insertGetId([
                'tenant_id' => $this->tenant->id,
                'code' => 'MAIN',
                'type' => 1,
                'is_active' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
    }

    /** @param array<int, array{revenue: string}> $points */
    private function sumRevenue(array $points): string
    {
        return array_reduce($points, static fn (string $carry, array $p): string => bcadd($carry, $p['revenue'], 2), '0.00');
    }
}
