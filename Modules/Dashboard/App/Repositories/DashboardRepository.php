<?php

declare(strict_types=1);

namespace Modules\Dashboard\App\Repositories;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Dashboard\App\Models\DashboardWidgetSnapshot;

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

    /**
     * Everything one store dashboard needs, in one query set.
     *
     * The six `tenantMetrics()` counters answer "how big is the store"; they do
     * not answer "what happened, and what needs me now", which is what an
     * operator opens this screen for. So this adds the period series, the
     * pipeline breakdown and the three short lists behind the counters, and
     * returns them together: one request, one cache entry, one loading state.
     *
     * Money stays a bcmath 2-decimal **string** throughout - never a float.
     */
    public function tenantSummary(int $tenantId, string $period): array
    {
        return [
            'metrics' => $this->tenantSummaryMetrics($tenantId, $period),
            'revenue_series' => $this->tenantRevenueSeries($tenantId, $period),
            'order_status' => $this->tenantOrderStatusBreakdown($tenantId, $period),
            'top_products' => $this->tenantTopProducts($tenantId, $period),
            'recent_orders' => $this->tenantRecentOrders($tenantId),
            'low_stock_items' => $this->tenantLowStockItems($tenantId),
        ];
    }

    /**
     * `tenantMetrics()` plus the figures a store actually leads with. Which of
     * these follow `$period` and which are current state is documented here
     * because the UI must not label a current-state count with a period.
     *
     * Period-scoped: `revenue`, `orders`, `paid_orders`, `aov`,
     * `new_customers`, `failed_payments`. Current state: everything else.
     */
    private function tenantSummaryMetrics(int $tenantId, string $period): array
    {
        $from = $this->periodStart($period);

        $paidOrders = DB::table('orders')->where('tenant_id', $tenantId)
            ->where('payment_status', 'paid')->where('created_at', '>=', $from)->count();
        $paidRevenue = $this->money(DB::table('payments')->where('tenant_id', $tenantId)
            ->where('status', 'paid')->where('paid_at', '>=', $from)->sum('amount'));

        return array_merge($this->tenantMetrics($tenantId, $period), [
            'paid_orders' => $paidOrders,
            // Average order value. `bcdiv` keeps it a string; a zero divisor is
            // "no orders", not an error, so it answers '0.00'.
            'aov' => $paidOrders > 0 ? bcdiv($paidRevenue, (string) $paidOrders, 2) : '0.00',
            'new_customers' => DB::table('users')->where('tenant_id', $tenantId)
                ->where('created_at', '>=', $from)->count(),
            'customers' => DB::table('users')->where('tenant_id', $tenantId)->count(),
            'failed_payments' => DB::table('payments')->where('tenant_id', $tenantId)
                ->where('status', 'failed')->where('created_at', '>=', $from)->count(),
            'pending_returns' => DB::table('return_requests')->where('tenant_id', $tenantId)
                ->where('status', 1)->count(),
        ]);
    }

    /**
     * Paid revenue and order count per bucket across the period, gap-filled so
     * a chart never has to guess at a missing day.
     *
     * `today` buckets hourly (`YYYY-MM-DD HH`), the others daily
     * (`YYYY-MM-DD`). Buckets are cut with `SUBSTR()` on the timestamp rather
     * than `DATE()`/`strftime()` because those two disagree between MySQL and
     * the SQLite the test suite runs on, while `SUBSTR` of a `DATETIME` yields
     * the same leading characters on both.
     */
    private function tenantRevenueSeries(int $tenantId, string $period): array
    {
        $width = $period === 'today' ? 13 : 10;
        $from = $this->periodStart($period);

        $revenue = DB::table('payments')
            ->selectRaw("SUBSTR(paid_at, 1, {$width}) as bucket, SUM(amount) as total")
            ->where('tenant_id', $tenantId)->where('status', 'paid')->where('paid_at', '>=', $from)
            ->groupBy('bucket')->pluck('total', 'bucket')->all();

        $orders = DB::table('orders')
            ->selectRaw("SUBSTR(created_at, 1, {$width}) as bucket, COUNT(*) as total")
            ->where('tenant_id', $tenantId)->where('created_at', '>=', $from)
            ->groupBy('bucket')->pluck('total', 'bucket')->all();

        return array_map(fn (string $bucket): array => [
            'bucket' => $bucket,
            'revenue' => $this->money($revenue[$bucket] ?? 0),
            'orders' => (int) ($orders[$bucket] ?? 0),
        ], $this->buckets($period));
    }

    /** Every bucket label in the period, in order, present or not. */
    private function buckets(string $period): array
    {
        if ($period === 'today') {
            $start = now()->startOfDay();

            return array_map(fn (int $hour): string => $start->copy()->addHours($hour)->format('Y-m-d H'), range(0, 23));
        }

        $days = $period === '30d' ? 30 : 7;
        $start = now()->subDays($days)->startOfDay();

        return array_map(fn (int $day): string => $start->copy()->addDays($day)->format('Y-m-d'), range(0, $days));
    }

    /**
     * The period's orders by status, heaviest first - the pipeline for what
     * came in, not a lifetime total dominated by old delivered orders.
     */
    private function tenantOrderStatusBreakdown(int $tenantId, string $period): array
    {
        return DB::table('orders')
            ->selectRaw('status, COUNT(*) as total')
            ->where('tenant_id', $tenantId)
            ->where('created_at', '>=', $this->periodStart($period))
            ->groupBy('status')->orderByDesc('total')
            ->get()
            ->map(fn ($row): array => ['status' => (string) $row->status, 'count' => (int) $row->total])
            ->all();
    }

    /**
     * Best sellers by units in the period. Reads the **denormalised**
     * `order_items.product_name` and `.sku` rather than joining the product and
     * its translations: it is what the customer bought under, it survives a
     * later rename, and it needs no locale. Cancelled and refunded orders are
     * excluded - they did not sell.
     */
    private function tenantTopProducts(int $tenantId, string $period): array
    {
        return DB::table('order_items as oi')->join('orders as o', 'o.id', '=', 'oi.order_id')
            ->selectRaw('oi.product_id, oi.product_name, oi.sku, SUM(oi.quantity) as quantity, SUM(oi.line_total) as revenue')
            ->where('oi.tenant_id', $tenantId)
            ->where('o.created_at', '>=', $this->periodStart($period))
            ->whereNotIn('o.status', ['cancelled', 'refunded'])
            ->groupBy('oi.product_id', 'oi.product_name', 'oi.sku')
            ->orderByDesc('quantity')
            ->limit(5)
            ->get()
            ->map(fn ($row): array => [
                'product_id' => $row->product_id === null ? null : (int) $row->product_id,
                'name' => (string) $row->product_name,
                'sku' => $row->sku === null ? null : (string) $row->sku,
                'quantity' => (int) $row->quantity,
                'revenue' => $this->money($row->revenue),
            ])->all();
    }

    /**
     * The latest orders, whatever their status - the "is anything happening"
     * feed. Current state by definition, so it ignores the period.
     */
    private function tenantRecentOrders(int $tenantId): array
    {
        return DB::table('orders as o')->leftJoin('users as u', 'u.id', '=', 'o.user_id')
            ->where('o.tenant_id', $tenantId)
            ->orderByDesc('o.id')
            ->limit(6)
            ->get([
                'o.id', 'o.order_number', 'o.status', 'o.payment_status', 'o.grand_total',
                'o.created_at', 'u.name as customer_name',
            ])
            ->map(fn ($row): array => [
                'id' => (int) $row->id,
                'order_number' => (string) $row->order_number,
                'status' => (string) $row->status,
                'payment_status' => (string) $row->payment_status,
                'grand_total' => $this->money($row->grand_total),
                'customer_name' => $row->customer_name === null ? null : (string) $row->customer_name,
                'created_at' => (string) $row->created_at,
            ])->all();
    }

    /**
     * The items behind the `low_stock` counter, scarcest first, so the count is
     * actionable instead of merely alarming. `available` is on-hand less
     * reserved, the same expression the counter thresholds on.
     */
    private function tenantLowStockItems(int $tenantId): array
    {
        $locale = app()->getLocale();

        return DB::table('inventory_balances as ib')
            ->join('product_variants as pv', 'pv.id', '=', 'ib.variant_id')
            ->leftJoin('inventory_locations as il', 'il.id', '=', 'ib.location_id')
            ->leftJoin('product_translations as pt', function ($join) use ($locale): void {
                $join->on('pt.product_id', '=', 'pv.product_id')->where('pt.locale', '=', $locale);
            })
            ->where('ib.tenant_id', $tenantId)
            ->whereNotNull('ib.low_stock_threshold')
            ->whereRaw('(ib.on_hand - ib.reserved) <= ib.low_stock_threshold')
            ->orderByRaw('(ib.on_hand - ib.reserved) asc')
            ->limit(5)
            ->get([
                'ib.variant_id', 'pv.product_id', 'pv.sku', 'pt.name as product_name',
                'il.code as location_code', 'ib.on_hand', 'ib.reserved', 'ib.low_stock_threshold',
            ])
            ->map(fn ($row): array => [
                'variant_id' => (int) $row->variant_id,
                'product_id' => (int) $row->product_id,
                'product_name' => $row->product_name === null ? null : (string) $row->product_name,
                'sku' => $row->sku === null ? null : (string) $row->sku,
                'location_code' => $row->location_code === null ? null : (string) $row->location_code,
                'available' => (int) $row->on_hand - (int) $row->reserved,
                'threshold' => (int) $row->low_stock_threshold,
            ])->all();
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
