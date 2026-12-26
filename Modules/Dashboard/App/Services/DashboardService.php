<?php

declare(strict_types=1);

namespace Modules\Dashboard\App\Services;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Modules\Core\App\Services\ReferenceDataCache;
use Modules\Dashboard\App\Contracts\DashboardRepositoryInterface;
use Modules\Dashboard\App\Contracts\DashboardServiceInterface;

class DashboardService implements DashboardServiceInterface
{
    private const PERIODS = ['today', '7d', '30d'];

    private const AGGREGATES = [
        'overview', 'revenue', 'orders', 'products', 'sales', 'orders_trend',
        'orders_by_status', 'payments_by_status', 'top_tenants', 'top_vendors',
        'catalog', 'customers', 'sales_trend', 'top_products',
    ];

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

    /**
     * Vendor keys backed by their own repository query instead of a slice of
     * vendorMetrics() — same mechanism as ADMIN_COMPOSITE, kept separate so
     * `slice()` and the existing five vendor keys stay untouched. Every one is
     * dual-scoped by tenant AND vendor inside the repository.
     */
    private const VENDOR_COMPOSITE = [
        'sales_trend' => 'vendorSalesTrend',
        'orders_by_status' => 'vendorOrdersByStatus',
        'top_products' => 'vendorTopProducts',
        'recent_orders' => 'vendorRecentOrders',
        'low_stock_items' => 'vendorLowStockItems',
    ];

    private const KEYS = [
        'admin-api' => [
            'overview', 'payment_health', 'vendor_approvals', 'support',
            // Composite widgets for the platform landing screen (2026-09-11).
            'orders_trend', 'orders_by_status', 'payments_by_status', 'top_tenants', 'top_vendors',
            'recent_orders', 'catalog', 'customers',
        ],
        'tenant-api' => ['overview', 'summary', 'revenue', 'orders', 'low_stock', 'products', 'support'],
        'vendor-api' => [
            'overview', 'sales', 'open_orders', 'low_stock', 'product_review',
            // Composite widgets for the vendor landing screen (2026-09-21).
            'sales_trend', 'orders_by_status', 'top_products', 'recent_orders', 'low_stock_items',
        ],
    ];

    public function __construct(private readonly DashboardRepositoryInterface $repository) {}

    public function widget(string $guard, int $actorId, string $key, string $period = 'today', ?int $tenantId = null, ?int $vendorId = null): array
    {
        if (! in_array($period, self::PERIODS, true) || ! in_array($key, self::KEYS[$guard] ?? [], true)) {
            throw (new ModelNotFoundException)->setModel('DashboardWidget', [$key]);
        }

        $ttl = in_array($key, self::AGGREGATES, true)
            ? min(300, max(0, (int) config('dashboard.cache_ttl_seconds', 300))) : 0;
        $cacheKey = implode(':', [$guard, $vendorId ?? 0, $key, $period, app()->getLocale(), now()->toDateString()]);

        return app(ReferenceDataCache::class)->remember('dashboard-aggregates', $tenantId, $cacheKey,
            fn (): array => [
                'key' => $key,
                'period' => $period,
                'available' => true,
                'data' => $this->data($guard, $key, $period, $tenantId, $vendorId),
                'generated_at' => now()->toIso8601String(),
                'cache_ttl_seconds' => $ttl,
            ], $ttl);
    }

    /**
     * `summary` is a **composite**, not a slice: it is the one key whose data is
     * not cut out of the guard's flat metric set, because the store dashboard
     * needs a series, a breakdown and three lists alongside the counters, and
     * one request for all of it beats seven.
     *
     * Admin composite keys in ADMIN_COMPOSITE are the same idea for the platform
     * landing screen — each maps to its own repository query.
     */
    private function data(string $guard, string $key, string $period, ?int $tenantId, ?int $vendorId): array
    {
        if ($key === 'summary') {
            return $this->repository->tenantSummary($this->required($tenantId), $period);
        }

        if ($guard === 'admin-api' && isset(self::ADMIN_COMPOSITE[$key])) {
            $method = self::ADMIN_COMPOSITE[$key];

            return $this->repository->{$method}($period, $tenantId);
        }

        if ($guard === 'vendor-api' && isset(self::VENDOR_COMPOSITE[$key])) {
            $method = self::VENDOR_COMPOSITE[$key];

            // Both scopes are mandatory here: a vendor composite without a
            // resolved workspace is a 404, never a platform-wide query.
            return $this->repository->{$method}($this->required($tenantId), $this->required($vendorId), $period);
        }

        $all = match ($guard) {
            'admin-api' => $this->repository->platformMetrics($period, $tenantId),
            'tenant-api' => $this->repository->tenantMetrics($this->required($tenantId), $period),
            'vendor-api' => $this->repository->vendorMetrics($this->required($tenantId), $this->required($vendorId), $period),
            default => throw (new ModelNotFoundException)->setModel('DashboardWidget', [$key]),
        };

        return $key === 'overview' ? $all : $this->slice($guard, $key, $all);
    }

    /**
     * Combine every vendor-api widget key into one response for `period`,
     * e.g. for `GET /api/vendor/v1/dashboard/summary`. Each key is produced
     * by the exact same `widget()` call the per-key endpoint uses (same
     * validation, same cache entry, same shape) — this method only fans out
     * and re-keys the results, it never re-implements a widget's data query.
     */
    public function vendorSummary(int $actorId, string $period, int $tenantId, int $vendorId): array
    {
        $summary = [];

        foreach (self::KEYS['vendor-api'] as $key) {
            $summary[$key] = $this->widget('vendor-api', $actorId, $key, $period, $tenantId, $vendorId);
        }

        return $summary;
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
