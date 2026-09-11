<?php

declare(strict_types=1);

namespace Modules\Dashboard\App\Services;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Cache;
use Modules\Dashboard\App\Contracts\DashboardServiceInterface;
use Modules\Dashboard\App\Repositories\DashboardRepository;

class DashboardService implements DashboardServiceInterface
{
    private const PERIODS = ['today', '7d', '30d'];

    /** Admin keys backed by their own repository query instead of a slice of platformMetrics(). */
    private const ADMIN_COMPOSITE = [
        'orders_trend' => 'platformOrdersTrend',
        'orders_by_status' => 'platformOrdersByStatus',
        'payments_by_status' => 'platformPaymentsByStatus',
        'top_tenants' => 'platformTopTenants',
        'top_vendors' => 'platformTopVendors',
        'recent_orders' => 'platformRecentOrders',
        'catalog' => 'platformCatalog',
        'customers' => 'platformCustomers',
    ];

    private const KEYS = [
        'admin-api' => [
            'overview', 'payment_health', 'vendor_approvals', 'support',
            // Composite widgets for the platform landing screen (2026-09-11).
            'orders_trend', 'orders_by_status', 'payments_by_status', 'top_tenants', 'top_vendors',
            'recent_orders', 'catalog', 'customers',
        ],
        'tenant-api' => ['overview', 'revenue', 'orders', 'low_stock', 'products', 'support'],
        'vendor-api' => ['overview', 'sales', 'open_orders', 'low_stock', 'product_review'],
    ];

    public function __construct(private readonly DashboardRepository $repository) {}

    public function widget(string $guard, int $actorId, string $key, string $period = 'today', ?int $tenantId = null, ?int $vendorId = null): array
    {
        if (! in_array($period, self::PERIODS, true) || ! in_array($key, self::KEYS[$guard] ?? [], true)) {
            throw (new ModelNotFoundException)->setModel('DashboardWidget', [$key]);
        }

        $ttl = (int) config('dashboard.cache_ttl_seconds', 300);
        $cacheKey = implode(':', ['dashboard', $guard, $actorId, $tenantId ?? 0, $vendorId ?? 0, $key, $period, 'base']);

        return Cache::remember($cacheKey, $ttl, function () use ($guard, $key, $period, $tenantId, $vendorId, $ttl): array {
            if ($guard === 'admin-api' && isset(self::ADMIN_COMPOSITE[$key])) {
                $method = self::ADMIN_COMPOSITE[$key];

                return [
                    'key' => $key,
                    'period' => $period,
                    'available' => true,
                    'data' => $this->repository->{$method}($period),
                    'generated_at' => now()->toIso8601String(),
                    'cache_ttl_seconds' => $ttl,
                ];
            }

            $all = match ($guard) {
                'admin-api' => $this->repository->platformMetrics($period),
                'tenant-api' => $this->repository->tenantMetrics($this->required($tenantId), $period),
                'vendor-api' => $this->repository->vendorMetrics($this->required($tenantId), $this->required($vendorId), $period),
                default => throw (new ModelNotFoundException)->setModel('DashboardWidget', [$key]),
            };

            return [
                'key' => $key,
                'period' => $period,
                'available' => true,
                'data' => $key === 'overview' ? $all : $this->slice($guard, $key, $all),
                'generated_at' => now()->toIso8601String(),
                'cache_ttl_seconds' => $ttl,
            ];
        });
    }

    private function required(?int $id): int
    {
        if ($id === null || $id < 1) {
            throw (new ModelNotFoundException)->setModel('DashboardScope');
        }

        return $id;
    }

    private function slice(string $guard, string $key, array $metrics): array
    {
        $map = [
            'revenue' => ['revenue'], 'orders' => ['orders', 'open_orders'], 'low_stock' => ['low_stock'],
            'products' => ['products'], 'support' => ['open_support_tickets'], 'sales' => ['sales'],
            'open_orders' => ['open_orders'], 'product_review' => ['product_review'],
            'payment_health' => ['failed_payments'], 'vendor_approvals' => ['pending_vendor_approvals'],
        ];

        return array_intersect_key($metrics, array_flip($map[$key] ?? []));
    }
}
