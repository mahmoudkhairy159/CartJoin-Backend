<?php

declare(strict_types=1);

namespace Modules\Dashboard\Tests\Feature;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Cache;
use Mockery;
use Modules\Dashboard\App\Contracts\DashboardRepositoryInterface;
use Modules\Dashboard\App\Services\DashboardService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DashboardServiceTest extends TestCase
{
    public function test_identical_widget_requests_reuse_cached_aggregate(): void
    {
        Cache::flush();
        config(['dashboard.cache_ttl_seconds' => 300]);

        $repository = Mockery::mock(DashboardRepositoryInterface::class);
        $repository->shouldReceive('tenantMetrics')->once()->with(17, 'today')->andReturn([
            'revenue' => '125.50', 'orders' => 3, 'open_orders' => 1,
            'low_stock' => 2, 'products' => 8, 'open_support_tickets' => 1,
        ]);

        $service = new DashboardService($repository);
        $first = $service->widget('tenant-api', 4, 'overview', 'today', 17);
        $second = $service->widget('tenant-api', 4, 'overview', 'today', 17);

        $this->assertSame($first, $second);
        $this->assertSame('125.50', $second['data']['revenue']);
    }

    public function test_cache_keys_separate_tenant_scopes(): void
    {
        Cache::flush();
        $repository = Mockery::mock(DashboardRepositoryInterface::class);
        $repository->shouldReceive('tenantMetrics')->once()->with(17, 'today')->andReturn($this->metrics(1));
        $repository->shouldReceive('tenantMetrics')->once()->with(18, 'today')->andReturn($this->metrics(9));

        $service = new DashboardService($repository);

        $this->assertSame(1, $service->widget('tenant-api', 4, 'orders', 'today', 17)['data']['orders']);
        $this->assertSame(9, $service->widget('tenant-api', 4, 'orders', 'today', 18)['data']['orders']);
    }

    /**
     * `summary` is the composite the store dashboard reads, so it must reach
     * `tenantSummary()` and not be run through the metric slicer, which would
     * quietly answer `[]` for a key its map does not know.
     */
    public function test_summary_is_served_by_the_composite_query_set(): void
    {
        Cache::flush();

        $repository = Mockery::mock(DashboardRepositoryInterface::class);
        $repository->shouldReceive('tenantSummary')->once()->with(17, '7d')->andReturn([
            'metrics' => ['revenue' => '10.00'],
            'revenue_series' => [['bucket' => '2026-09-01', 'revenue' => '10.00', 'orders' => 1]],
            'order_status' => [], 'top_products' => [], 'recent_orders' => [], 'low_stock_items' => [],
        ]);
        $repository->shouldNotReceive('tenantMetrics');

        $widget = (new DashboardService($repository))->widget('tenant-api', 4, 'summary', '7d', 17);

        $this->assertSame('summary', $widget['key']);
        $this->assertSame('10.00', $widget['data']['metrics']['revenue']);
        $this->assertCount(1, $widget['data']['revenue_series']);
    }

    public function test_summary_keeps_recent_orders_and_inventory_live(): void
    {
        Cache::flush();

        $repository = Mockery::mock(DashboardRepositoryInterface::class);
        $repository->shouldReceive('tenantSummary')->twice()->with(17, 'today')->andReturn(['metrics' => []]);
        $repository->shouldReceive('tenantSummary')->once()->with(18, 'today')->andReturn(['metrics' => []]);

        $service = new DashboardService($repository);
        $service->widget('tenant-api', 4, 'summary', 'today', 17);
        $service->widget('tenant-api', 4, 'summary', 'today', 17);
        $service->widget('tenant-api', 4, 'summary', 'today', 18);
    }

    /** The composite exists on the store surface only. */
    public function test_summary_is_not_a_platform_or_vendor_widget(): void
    {
        $this->expectException(ModelNotFoundException::class);

        (new DashboardService(Mockery::mock(DashboardRepositoryInterface::class)))
            ->widget('admin-api', 4, 'summary', 'today');
    }

    public function test_guard_incompatible_widget_is_not_resolved(): void
    {
        $this->expectException(ModelNotFoundException::class);

        $service = new DashboardService(Mockery::mock(DashboardRepositoryInterface::class));
        $service->widget('vendor-api', 4, 'payment_health', 'today', 17, 3);
    }

    /**
     * `vendorSummary()` backs `GET /api/vendor/v1/dashboard/summary` — it must
     * combine all five vendor widget keys for the same period by calling the
     * exact same `widget()` method the per-key endpoint uses (one cache entry
     * per key, exactly as `show()` produces them individually), rather than
     * duplicating `vendorMetrics()`/slicing logic.
     */
    public function test_vendor_summary_combines_every_vendor_widget_key(): void
    {
        Cache::flush();

        $repository = Mockery::mock(DashboardRepositoryInterface::class);
        $repository->shouldReceive('vendorMetrics')->times(5)->with(17, 3, 'today')->andReturn([
            'sales' => '42.00', 'open_orders' => 2, 'low_stock' => 1, 'product_review' => 5,
        ]);
        $this->stubVendorComposites($repository);

        $summary = (new DashboardService($repository))->vendorSummary(4, 'today', 17, 3);

        $this->assertSame([
            'overview', 'sales', 'open_orders', 'low_stock', 'product_review',
            'sales_trend', 'orders_by_status', 'top_products', 'recent_orders', 'low_stock_items',
        ], array_keys($summary));
        $this->assertSame('42.00', $summary['sales']['data']['sales']);
        $this->assertSame(2, $summary['open_orders']['data']['open_orders']);
        $this->assertSame('hour', $summary['sales_trend']['data']['granularity']);
        $this->assertSame([], $summary['recent_orders']['data']['items']);
    }

    /**
     * The five composite vendor keys must each reach their own repository
     * query — never the metric slicer, which would silently answer `[]`.
     */
    #[DataProvider('vendorCompositeKeys')]
    public function test_each_vendor_composite_key_is_served_by_its_own_query(string $key, string $method): void
    {
        Cache::flush();

        $repository = Mockery::mock(DashboardRepositoryInterface::class);
        $repository->shouldReceive($method)->once()->with(17, 3, '7d')->andReturn(['items' => ['marker']]);
        $repository->shouldNotReceive('vendorMetrics');

        $widget = (new DashboardService($repository))->widget('vendor-api', 4, $key, '7d', 17, 3);

        $this->assertSame($key, $widget['key']);
        $this->assertSame('7d', $widget['period']);
        $this->assertTrue($widget['available']);
        $this->assertSame(in_array($key, ['recent_orders', 'low_stock_items'], true) ? 0 : 300, $widget['cache_ttl_seconds']);
        $this->assertNotNull($widget['generated_at']);
        $this->assertSame(['marker'], $widget['data']['items']);
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function vendorCompositeKeys(): array
    {
        return [
            'sales_trend' => ['sales_trend', 'vendorSalesTrend'],
            'orders_by_status' => ['orders_by_status', 'vendorOrdersByStatus'],
            'top_products' => ['top_products', 'vendorTopProducts'],
            'recent_orders' => ['recent_orders', 'vendorRecentOrders'],
            'low_stock_items' => ['low_stock_items', 'vendorLowStockItems'],
        ];
    }

    /**
     * A vendor composite without a resolved workspace must 404 rather than
     * fall through to an unscoped query.
     */
    public function test_vendor_composite_requires_both_tenant_and_vendor_scope(): void
    {
        $this->expectException(ModelNotFoundException::class);

        (new DashboardService(Mockery::mock(DashboardRepositoryInterface::class)))
            ->widget('vendor-api', 4, 'sales_trend', 'today', 17);
    }

    /** `orders_by_status` / `recent_orders` exist on both surfaces and must not cross over. */
    public function test_admin_composites_are_untouched_by_the_vendor_map(): void
    {
        Cache::flush();

        $repository = Mockery::mock(DashboardRepositoryInterface::class);
        $repository->shouldReceive('platformRecentOrders')->once()->with('today', null)->andReturn(['items' => []]);
        $repository->shouldNotReceive('vendorRecentOrders');

        (new DashboardService($repository))->widget('admin-api', 4, 'recent_orders', 'today');
    }

    /** Calling `widget()` per key directly beforehand primes the same cache `vendorSummary()` then hits. */
    public function test_vendor_summary_shares_the_per_key_cache_with_the_individual_endpoint(): void
    {
        Cache::flush();

        $repository = Mockery::mock(DashboardRepositoryInterface::class);
        // 1 call to pre-warm 'sales' below + 4 more for the remaining keys
        // `vendorSummary()` still has to resolve fresh — never a 6th call
        // for the already-cached 'sales' entry.
        $repository->shouldReceive('vendorMetrics')->times(5)->with(17, 3, 'today')->andReturn([
            'sales' => '0.00', 'open_orders' => 0, 'low_stock' => 0, 'product_review' => 0,
        ]);
        $this->stubVendorComposites($repository);

        $service = new DashboardService($repository);
        // Pre-warm exactly one of the five keys' cache entries via the
        // per-key path (`widget()` is what `show()` calls).
        $service->widget('vendor-api', 4, 'sales', 'today', 17, 3);

        // `vendorSummary()` must reuse that cached entry for 'sales' instead
        // of issuing a second `vendorMetrics()` call for it.
        $summary = $service->vendorSummary(4, 'today', 17, 3);

        $this->assertSame('0.00', $summary['sales']['data']['sales']);
    }

    /** Minimal shaped returns for the five composite vendor repository queries. */
    private function stubVendorComposites(Mockery\MockInterface $repository): void
    {
        $repository->shouldReceive('vendorSalesTrend')->andReturn(['granularity' => 'hour', 'points' => []]);
        $repository->shouldReceive('vendorOrdersByStatus')->andReturn(['items' => []]);
        $repository->shouldReceive('vendorTopProducts')->andReturn(['items' => []]);
        $repository->shouldReceive('vendorRecentOrders')->andReturn(['items' => []]);
        $repository->shouldReceive('vendorLowStockItems')->andReturn(['items' => []]);
    }

    private function metrics(int $orders): array
    {
        return ['revenue' => '0.00', 'orders' => $orders, 'open_orders' => 0, 'low_stock' => 0, 'products' => 0, 'open_support_tickets' => 0];
    }
}
