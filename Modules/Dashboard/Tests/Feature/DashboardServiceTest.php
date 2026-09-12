<?php

declare(strict_types=1);

namespace Modules\Dashboard\Tests\Feature;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Cache;
use Mockery;
use Modules\Dashboard\App\Repositories\DashboardRepository;
use Modules\Dashboard\App\Services\DashboardService;
use Tests\TestCase;

class DashboardServiceTest extends TestCase
{
    public function test_identical_widget_requests_reuse_cached_aggregate(): void
    {
        Cache::flush();
        config(['dashboard.cache_ttl_seconds' => 300]);

        $repository = Mockery::mock(DashboardRepository::class);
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
        $repository = Mockery::mock(DashboardRepository::class);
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

        $repository = Mockery::mock(DashboardRepository::class);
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

    /** One composite request per period per store, like every other widget. */
    public function test_summary_is_cached_per_store(): void
    {
        Cache::flush();

        $repository = Mockery::mock(DashboardRepository::class);
        $repository->shouldReceive('tenantSummary')->once()->with(17, 'today')->andReturn(['metrics' => []]);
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

        (new DashboardService(Mockery::mock(DashboardRepository::class)))
            ->widget('admin-api', 4, 'summary', 'today');
    }

    public function test_guard_incompatible_widget_is_not_resolved(): void
    {
        $this->expectException(ModelNotFoundException::class);

        $service = new DashboardService(Mockery::mock(DashboardRepository::class));
        $service->widget('vendor-api', 4, 'payment_health', 'today', 17, 3);
    }

    private function metrics(int $orders): array
    {
        return ['revenue' => '0.00', 'orders' => $orders, 'open_orders' => 0, 'low_stock' => 0, 'products' => 0, 'open_support_tickets' => 0];
    }
}
