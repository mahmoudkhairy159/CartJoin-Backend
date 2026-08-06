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
