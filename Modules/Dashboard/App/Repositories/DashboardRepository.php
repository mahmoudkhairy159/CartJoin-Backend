<?php

declare(strict_types=1);

namespace Modules\Dashboard\App\Repositories;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Dashboard\App\Models\DashboardWidgetSnapshot;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Models\Vendor;

class DashboardRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return DashboardWidgetSnapshot::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    public function tenantMetrics(int $tenantId, string $period): array
    {
        $from = $this->periodStart($period);

        return [
            'revenue' => $this->money(DB::table('payments')->where('tenant_id', $tenantId)->where('status', 'paid')->where('paid_at', '>=', $from)->sum('amount')),
            'orders' => DB::table('orders')->where('tenant_id', $tenantId)->where('created_at', '>=', $from)->count(),
            'open_orders' => DB::table('orders')->where('tenant_id', $tenantId)->whereIn('status', ['pending', 'confirmed', 'processing'])->count(),
            'low_stock' => DB::table('inventory_balances')->where('tenant_id', $tenantId)->whereNotNull('low_stock_threshold')->whereRaw('(on_hand - reserved) <= low_stock_threshold')->count(),
            'products' => DB::table('products')->where('tenant_id', $tenantId)->count(),
            'open_support_tickets' => DB::table('support_tickets')->where('tenant_id', $tenantId)->whereIn('status', [1, 2])->count(),
        ];
    }

    public function vendorMetrics(int $tenantId, int $vendorId, string $period): array
    {
        $from = $this->periodStart($period);
        $lines = DB::table('order_items as oi')->join('orders as o', 'o.id', '=', 'oi.order_id')->join('products as p', function ($join): void {
            $join->on('p.id', '=', 'oi.product_id')->on('p.tenant_id', '=', 'oi.tenant_id');
        })->where('oi.tenant_id', $tenantId)->where('p.vendor_id', $vendorId);

        return [
            'sales' => $this->money((clone $lines)->where('o.payment_status', 'paid')->where('o.created_at', '>=', $from)->sum('oi.line_total')),
            'open_orders' => (clone $lines)->whereIn('o.status', ['pending', 'confirmed', 'processing'])->distinct()->count('o.id'),
            'low_stock' => DB::table('inventory_balances as ib')->join('product_variants as pv', 'pv.id', '=', 'ib.variant_id')->join('products as p', 'p.id', '=', 'pv.product_id')->where('ib.tenant_id', $tenantId)->where('p.tenant_id', $tenantId)->where('p.vendor_id', $vendorId)->whereNotNull('ib.low_stock_threshold')->whereRaw('(ib.on_hand - ib.reserved) <= ib.low_stock_threshold')->count(),
            'product_review' => DB::table('products')->where('tenant_id', $tenantId)->where('vendor_id', $vendorId)->where('status', 5)->count(),
        ];
    }

    public function platformMetrics(string $period): array
    {
        // Intentionally platform-wide: this method is reachable only from the
        // admin dashboard surface and aggregates all tenants by definition.
        $from = $this->periodStart($period);

        return [
            'revenue' => $this->money(DB::table('payments')->where('status', 'paid')->where('paid_at', '>=', $from)->sum('amount')),
            'orders' => DB::table('orders')->where('created_at', '>=', $from)->count(),
            'tenants' => DB::table('tenants')->count(),
            'vendors' => DB::table('vendors')->count(),
            'failed_payments' => DB::table('payments')->where('status', 'failed')->where('created_at', '>=', $from)->count(),
            'pending_vendor_approvals' => DB::table('tenant_vendors')->where('status', 1)->count(),
            'open_support_tickets' => DB::table('support_tickets')->whereIn('status', [1, 2])->count(),
        ];
    }

    // -----------------------------------------------------------------
    // Composite admin widgets (2026-09-11). Platform-wide by definition;
    // reachable only from the admin dashboard surface. Money stays a bcmath
    // 2dp string end-to-end; every other figure is an integer count.
    // -----------------------------------------------------------------

    /**
     * Orders placed and paid revenue per bucket across the period: hourly
     * buckets for `today`, daily buckets otherwise. Empty buckets are zero
     * filled so the chart never has to guess the axis.
     */
    public function platformOrdersTrend(string $period): array
    {
        $from = $this->periodStart($period);
        $hourly = $period === 'today';
        $format = $hourly ? 'Y-m-d H:00' : 'Y-m-d';

        $orders = DB::table('orders')
            ->selectRaw($this->bucketExpression('created_at', $hourly).' as bucket, COUNT(*) as orders')
            ->where('created_at', '>=', $from)
            ->groupBy('bucket')
            ->pluck('orders', 'bucket');

        $revenue = DB::table('payments')
            ->selectRaw($this->bucketExpression('paid_at', $hourly).' as bucket, SUM(amount) as revenue')
            ->where('status', 'paid')
            ->where('paid_at', '>=', $from)
            ->groupBy('bucket')
            ->pluck('revenue', 'bucket');

        $points = [];
        $cursor = $from->copy();
        $end = now();
        while ($cursor <= $end) {
            $key = $cursor->format($format);
            $points[] = [
                'bucket' => $key,
                'orders' => (int) ($orders[$key] ?? 0),
                'revenue' => $this->money($revenue[$key] ?? 0),
            ];
            $hourly ? $cursor->addHour() : $cursor->addDay();
        }

        return ['granularity' => $hourly ? 'hour' : 'day', 'points' => $points];
    }

    /** Orders created in the period, grouped by their status string. */
    public function platformOrdersByStatus(string $period): array
    {
        $rows = DB::table('orders')
            ->selectRaw('status, COUNT(*) as count')
            ->where('created_at', '>=', $this->periodStart($period))
            ->groupBy('status')
            ->orderByDesc('count')
            ->get();

        return ['items' => $rows->map(fn ($row): array => ['status' => (string) $row->status, 'count' => (int) $row->count])->values()->all()];
    }

    /** Payments created in the period, grouped by status, with the money per bucket. */
    public function platformPaymentsByStatus(string $period): array
    {
        $rows = DB::table('payments')
            ->selectRaw('status, COUNT(*) as count, SUM(amount) as amount')
            ->where('created_at', '>=', $this->periodStart($period))
            ->groupBy('status')
            ->orderByDesc('count')
            ->get();

        return ['items' => $rows->map(fn ($row): array => [
            'status' => (string) $row->status,
            'count' => (int) $row->count,
            'amount' => $this->money($row->amount ?? 0),
        ])->values()->all()];
    }

    /** Top five tenants by paid revenue in the period, with their order count. */
    public function platformTopTenants(string $period): array
    {
        $from = $this->periodStart($period);
        $rows = DB::table('payments')
            ->selectRaw('tenant_id, SUM(amount) as revenue, COUNT(*) as payments')
            ->where('status', 'paid')
            ->where('paid_at', '>=', $from)
            ->groupBy('tenant_id')
            ->orderByDesc('revenue')
            ->limit(5)
            ->get();

        $orders = DB::table('orders')
            ->selectRaw('tenant_id, COUNT(*) as orders')
            ->where('created_at', '>=', $from)
            ->whereIn('tenant_id', $rows->pluck('tenant_id'))
            ->groupBy('tenant_id')
            ->pluck('orders', 'tenant_id');

        $names = Tenant::query()->whereIn('id', $rows->pluck('tenant_id'))->get()->keyBy('id');

        return ['items' => $rows->map(fn ($row): array => [
            'tenant_id' => (int) $row->tenant_id,
            'name' => $names[$row->tenant_id]?->name,
            'revenue' => $this->money($row->revenue ?? 0),
            'orders' => (int) ($orders[$row->tenant_id] ?? 0),
        ])->values()->all()];
    }

    /** Top five vendors by paid order value in the period (vendor-owned orders only). */
    public function platformTopVendors(string $period): array
    {
        $rows = DB::table('orders')
            ->selectRaw('vendor_id, SUM(grand_total) as revenue, COUNT(*) as orders')
            ->whereNotNull('vendor_id')
            ->where('payment_status', 'paid')
            ->where('created_at', '>=', $this->periodStart($period))
            ->groupBy('vendor_id')
            ->orderByDesc('revenue')
            ->limit(5)
            ->get();

        // `vendors.name` is an Astrotomic translation, so names resolve through the model.
        $names = Vendor::query()->whereIn('id', $rows->pluck('vendor_id'))->get()->keyBy('id');

        return ['items' => $rows->map(fn ($row): array => [
            'vendor_id' => (int) $row->vendor_id,
            'name' => $names[$row->vendor_id]?->name,
            'revenue' => $this->money($row->revenue ?? 0),
            'orders' => (int) $row->orders,
        ])->values()->all()];
    }

    /** The eight most recent orders platform-wide, independent of the period. */
    public function platformRecentOrders(string $period): array
    {
        $rows = DB::table('orders as o')
            ->leftJoin('users as u', 'u.id', '=', 'o.user_id')
            ->select('o.id', 'o.order_number', 'o.tenant_id', 'o.vendor_id', 'o.status', 'o.payment_status', 'o.grand_total', 'o.created_at', 'u.name as customer')
            ->orderByDesc('o.created_at')
            ->limit(8)
            ->get();

        $names = Tenant::query()->whereIn('id', $rows->pluck('tenant_id')->unique())->get()->keyBy('id');

        return ['items' => $rows->map(fn ($row): array => [
            'id' => (int) $row->id,
            'order_number' => (string) $row->order_number,
            'tenant_id' => (int) $row->tenant_id,
            'tenant' => $names[$row->tenant_id]?->name,
            'vendor_id' => $row->vendor_id === null ? null : (int) $row->vendor_id,
            'customer' => $row->customer,
            'status' => (string) $row->status,
            'payment_status' => (string) $row->payment_status,
            'grand_total' => $this->money($row->grand_total ?? 0),
            'created_at' => $row->created_at ? Carbon::parse($row->created_at)->toIso8601String() : null,
        ])->values()->all()];
    }

    /** Catalog health, independent of the period. Status ints are ProductStatus / ReviewStatus. */
    public function platformCatalog(string $period): array
    {
        return [
            'products' => DB::table('products')->count(),
            'active_products' => DB::table('products')->where('status', 2)->count(),
            'products_under_review' => DB::table('products')->where('status', 5)->count(),
            'categories' => DB::table('categories')->count(),
            'brands' => DB::table('brands')->count(),
            'pending_reviews' => DB::table('reviews')->where('status', 1)->count(),
        ];
    }

    /** Customer and marketplace population counters; `new_users` honours the period. */
    public function platformCustomers(string $period): array
    {
        return [
            'users' => DB::table('users')->count(),
            'new_users' => DB::table('users')->where('created_at', '>=', $this->periodStart($period))->count(),
            'active_tenants' => DB::table('tenants')->where('is_active', 1)->count(),
            'active_vendors' => DB::table('vendors')->where('is_active', 1)->count(),
            'approved_vendor_links' => DB::table('tenant_vendors')->where('status', 2)->count(),
            'pending_vendor_approvals' => DB::table('tenant_vendors')->where('status', 1)->count(),
        ];
    }

    /** Driver-portable bucket expression (MySQL in production, SQLite in the test suite). */
    private function bucketExpression(string $column, bool $hourly): string
    {
        $driver = DB::getDriverName();
        if ($driver === 'sqlite') {
            return $hourly
                ? "strftime('%Y-%m-%d %H:00', {$column})"
                : "strftime('%Y-%m-%d', {$column})";
        }

        return $hourly
            ? "DATE_FORMAT({$column}, '%Y-%m-%d %H:00')"
            : "DATE_FORMAT({$column}, '%Y-%m-%d')";
    }

    private function periodStart(string $period): Carbon
    {
        return match ($period) {
            '7d' => now()->subDays(7),
            '30d' => now()->subDays(30),
            default => now()->startOfDay(),
        };
    }

    private function money(int|float|string $value): string
    {
        return bcadd((string) $value, '0', 2);
    }
}
