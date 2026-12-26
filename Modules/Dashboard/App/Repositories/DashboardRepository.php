<?php

declare(strict_types=1);

namespace Modules\Dashboard\App\Repositories;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Dashboard\App\Contracts\DashboardRepositoryInterface;
use Modules\Dashboard\App\Models\DashboardWidgetSnapshot;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\SupportTicket\App\Enums\SupportTicketStatus;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Models\Vendor;

class DashboardRepository extends CustomBaseRepository implements DashboardRepositoryInterface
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
            'revenue' => $this->money(DB::table('payments')->where('tenant_id', $tenantId)->where('status', PaymentStatusCode::PAID->value)->where('paid_at', '>=', $from)->sum('amount')),
            'orders' => DB::table('orders')->where('tenant_id', $tenantId)->where('created_at', '>=', $from)->count(),
            'open_orders' => DB::table('orders')->where('tenant_id', $tenantId)->whereIn('status', [OrderStatusCode::PENDING->value, OrderStatusCode::CONFIRMED->value, OrderStatusCode::PROCESSING->value])->count(),
            'low_stock' => DB::table('inventory_balances')->where('tenant_id', $tenantId)->whereNotNull('low_stock_threshold')->whereRaw('(on_hand - reserved) <= low_stock_threshold')->count(),
            'products' => DB::table('products')->where('tenant_id', $tenantId)->count(),
            'open_support_tickets' => DB::table('support_tickets')->where('tenant_id', $tenantId)->whereIn('status', SupportTicketStatus::openValues())->count(),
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
            ->where('payment_status', PaymentStatusCode::PAID->value)->where('created_at', '>=', $from)->count();
        $paidRevenue = $this->money(DB::table('payments')->where('tenant_id', $tenantId)
            ->where('status', PaymentStatusCode::PAID->value)->where('paid_at', '>=', $from)->sum('amount'));

        return array_merge($this->tenantMetrics($tenantId, $period), [
            'paid_orders' => $paidOrders,
            // Average order value. `bcdiv` keeps it a string; a zero divisor is
            // "no orders", not an error, so it answers '0.00'.
            'aov' => $paidOrders > 0 ? bcdiv($paidRevenue, (string) $paidOrders, 2) : '0.00',
            'new_customers' => DB::table('tenant_customers')->where('tenant_id', $tenantId)
                ->where('created_at', '>=', $from)->count(),
            'customers' => DB::table('tenant_customers')->where('tenant_id', $tenantId)->count(),
            'first_registration_customers' => DB::table('users')->where('tenant_id', $tenantId)->where('is_guest', 0)->count(),
            'failed_payments' => DB::table('payments')->where('tenant_id', $tenantId)
                ->where('status', PaymentStatusCode::FAILED->value)->where('created_at', '>=', $from)->count(),
            'pending_returns' => DB::table('return_requests')->where('tenant_id', $tenantId)
                ->where('status', 1)->count(),
        ]);
    }

    /**
     * Paid revenue and order count per bucket across the period, gap-filled so
     * a chart never has to guess at a missing day.
     *
     * `today` buckets hourly, the others daily, through the same
     * `bucketExpression()` the platform trend uses — one bucketing mechanism in
     * the module rather than two that have to be kept in step.
     */
    private function tenantRevenueSeries(int $tenantId, string $period): array
    {
        $from = $this->periodStart($period);
        $hourly = $period === 'today';
        $format = $hourly ? 'Y-m-d H:00' : 'Y-m-d';

        $revenue = DB::table('payments')
            ->selectRaw($this->bucketExpression('paid_at', $hourly).' as bucket, SUM(amount) as revenue')
            ->where('tenant_id', $tenantId)->where('status', PaymentStatusCode::PAID->value)->where('paid_at', '>=', $from)
            ->groupBy('bucket')->pluck('revenue', 'bucket');

        $orders = DB::table('orders')
            ->selectRaw($this->bucketExpression('created_at', $hourly).' as bucket, COUNT(*) as orders')
            ->where('tenant_id', $tenantId)->where('created_at', '>=', $from)
            ->groupBy('bucket')->pluck('orders', 'bucket');

        $points = [];
        $cursor = $hourly ? now()->startOfDay() : $from->copy()->startOfDay();
        $end = now();

        while ($cursor <= $end) {
            $key = $cursor->format($format);
            $points[] = [
                'bucket' => $key,
                'revenue' => $this->money($revenue[$key] ?? 0),
                'orders' => (int) ($orders[$key] ?? 0),
            ];
            $hourly ? $cursor->addHour() : $cursor->addDay();
        }

        return $points;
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
            ->map(fn ($row): array => ['status' => OrderStatusCode::from((int) $row->status)->wireName(), 'count' => (int) $row->total])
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
            ->whereNotIn('o.status', [OrderStatusCode::CANCELLED->value, OrderStatusCode::REFUNDED->value])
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
                'status' => OrderStatusCode::from((int) $row->status)->wireName(),
                'payment_status' => PaymentStatusCode::from((int) $row->payment_status)->wireName(),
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
            'sales' => $this->money((clone $lines)->where('o.payment_status', PaymentStatusCode::PAID->value)->where('o.created_at', '>=', $from)->sum('oi.line_total')),
            'open_orders' => (clone $lines)->whereIn('o.status', [OrderStatusCode::PENDING->value, OrderStatusCode::CONFIRMED->value, OrderStatusCode::PROCESSING->value])->distinct()->count('o.id'),
            'low_stock' => DB::table('inventory_balances as ib')->join('product_variants as pv', 'pv.id', '=', 'ib.variant_id')->join('products as p', 'p.id', '=', 'pv.product_id')->where('ib.tenant_id', $tenantId)->where('p.tenant_id', $tenantId)->where('p.vendor_id', $vendorId)->whereNotNull('ib.low_stock_threshold')->whereRaw('(ib.on_hand - ib.reserved) <= ib.low_stock_threshold')->count(),
            'product_review' => DB::table('products')->where('tenant_id', $tenantId)->where('vendor_id', $vendorId)->where('status', 5)->count(),
        ];
    }

    // -----------------------------------------------------------------
    // Composite vendor widgets (2026-09-21). Always dual-scoped by tenant AND
    // vendor, so a vendor never sees a sibling's figures.
    //
    // Ownership rule: every ORDER-derived widget below scopes on the FROZEN
    // ownership snapshot — `order_items.vendor_id` (line grain) or
    // `orders.vendor_id` (order grain) — never on the live `products.vendor_id`
    // join `vendorMetrics()` still uses. A product that later changes vendor or
    // is deleted must not retroactively move historical money between vendors
    // (AUTH-001). `vendorLowStockItems()` is the one exception and is explained
    // at its own site. Money stays a bcmath 2dp string end-to-end.
    // -----------------------------------------------------------------

    /**
     * Orders placed and the vendor's own paid line revenue per bucket across
     * the period: hourly buckets for `today`, daily buckets otherwise, zero
     * filled so the chart never has to guess the axis.
     *
     * Revenue is the sum of the vendor's OWN `order_items.line_total` on paid
     * orders — not `orders.grand_total` and not `payments.amount`, both of
     * which are order-grain and would over-report on a shared order.
     */
    public function vendorSalesTrend(int $tenantId, int $vendorId, string $period): array
    {
        $from = $this->periodStart($period);
        $hourly = $period === 'today';
        $format = $hourly ? 'Y-m-d H:00' : 'Y-m-d';

        // Frozen ownership snapshot (AUTH-001): `oi.vendor_id`, not a live
        // join to `products.vendor_id`.
        $base = fn () => DB::table('order_items as oi')
            ->join('orders as o', 'o.id', '=', 'oi.order_id')
            ->where('oi.tenant_id', $tenantId)
            ->where('oi.vendor_id', $vendorId)
            ->where('o.created_at', '>=', $from);

        $orders = $base()
            ->selectRaw($this->bucketExpression('o.created_at', $hourly).' as bucket, COUNT(DISTINCT o.id) as orders')
            ->groupBy('bucket')
            ->pluck('orders', 'bucket');

        $revenue = $base()
            ->selectRaw($this->bucketExpression('o.created_at', $hourly).' as bucket, SUM(oi.line_total) as revenue')
            ->where('o.payment_status', PaymentStatusCode::PAID->value)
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

    /**
     * The vendor's orders created in the period, grouped by `orders.status`,
     * with the order money per status.
     *
     * The grain is the ORDER, so ownership is `orders.vendor_id` — the
     * immutable per-order snapshot frozen at checkout (AUTH-001). Checkout
     * writes one order per vendor group, so `grand_total` is this vendor's own
     * money, not a share of someone else's order.
     */
    public function vendorOrdersByStatus(int $tenantId, int $vendorId, string $period): array
    {
        $rows = DB::table('orders')
            ->selectRaw('status, COUNT(*) as count, SUM(grand_total) as amount')
            ->where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId)
            ->where('created_at', '>=', $this->periodStart($period))
            ->groupBy('status')
            ->orderByDesc('count')
            ->get();

        return ['items' => $rows->map(fn ($row): array => [
            'status' => OrderStatusCode::from((int) $row->status)->wireName(),
            'count' => (int) $row->count,
            'amount' => $this->money($row->amount ?? 0),
        ])->values()->all()];
    }

    /**
     * The vendor's top five products by their own paid line revenue in the
     * period.
     *
     * Reads the denormalised `order_items.product_name` / `.sku` snapshots
     * rather than joining `products` and its translations: it is what the
     * customer bought under, it survives a rename, it needs no locale, and a
     * product deleted since still reports. Ownership is the frozen
     * `oi.vendor_id` (AUTH-001).
     */
    public function vendorTopProducts(int $tenantId, int $vendorId, string $period): array
    {
        $rows = DB::table('order_items as oi')
            ->join('orders as o', 'o.id', '=', 'oi.order_id')
            ->selectRaw('oi.product_id, oi.product_name, oi.sku, SUM(oi.quantity) as quantity, SUM(oi.line_total) as revenue')
            ->where('oi.tenant_id', $tenantId)
            ->where('oi.vendor_id', $vendorId)
            ->where('o.payment_status', PaymentStatusCode::PAID->value)
            ->where('o.created_at', '>=', $this->periodStart($period))
            ->groupBy('oi.product_id', 'oi.product_name', 'oi.sku')
            ->orderByDesc('revenue')
            ->limit(5)
            ->get();

        return ['items' => $rows->map(fn ($row): array => [
            'product_id' => $row->product_id === null ? null : (int) $row->product_id,
            'name' => $row->product_name === null ? null : (string) $row->product_name,
            'sku' => $row->sku === null ? null : (string) $row->sku,
            'quantity' => (int) $row->quantity,
            'revenue' => $this->money($row->revenue ?? 0),
        ])->values()->all()];
    }

    /**
     * The vendor's eight most recent orders, independent of the period — this
     * is the "is anything happening" feed, not a period report.
     *
     * `grand_total` is the ORDER total, deliberately: the grain here is the
     * order and ownership is the frozen `orders.vendor_id` snapshot (AUTH-001),
     * and checkout creates exactly one order per vendor group — so an order
     * belongs to at most one vendor and its `grand_total` IS this vendor's own
     * money. Should that ever stop holding, this field would over-report and
     * must be replaced by the vendor's own line-total share.
     */
    public function vendorRecentOrders(int $tenantId, int $vendorId, string $period): array
    {
        $rows = DB::table('orders as o')
            ->leftJoin('users as u', 'u.id', '=', 'o.user_id')
            ->select('o.id', 'o.order_number', 'o.status', 'o.payment_status', 'o.grand_total', 'o.created_at', 'u.name as customer')
            ->where('o.tenant_id', $tenantId)
            ->where('o.vendor_id', $vendorId)
            ->orderByDesc('o.id')
            ->limit(8)
            ->get();

        return ['items' => $rows->map(fn ($row): array => [
            'id' => (int) $row->id,
            'order_number' => $row->order_number === null ? null : (string) $row->order_number,
            'status' => OrderStatusCode::from((int) $row->status)->wireName(),
            'payment_status' => PaymentStatusCode::from((int) $row->payment_status)->wireName(),
            'grand_total' => $this->money($row->grand_total ?? 0),
            'customer' => $row->customer === null ? null : (string) $row->customer,
            'created_at' => $row->created_at ? Carbon::parse($row->created_at)->toIso8601String() : null,
        ])->values()->all()];
    }

    /**
     * The items behind the vendor's `low_stock` counter, scarcest first, so the
     * count is actionable instead of merely alarming. Independent of the
     * period: stock is current state.
     *
     * Ownership here is the LIVE `products.vendor_id`, unlike every other
     * widget in this block — inventory is not an order: it is the stock the
     * vendor owns *now*, and there is no frozen snapshot of it to read. This
     * uses exactly the predicate `vendorMetrics()['low_stock']` counts with, so
     * the list and the counter can never disagree.
     */
    public function vendorLowStockItems(int $tenantId, int $vendorId, string $period): array
    {
        $locale = app()->getLocale();

        $rows = DB::table('inventory_balances as ib')
            ->join('product_variants as pv', 'pv.id', '=', 'ib.variant_id')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->leftJoin('product_translations as pt', function ($join) use ($locale): void {
                $join->on('pt.product_id', '=', 'p.id')->where('pt.locale', '=', $locale);
            })
            ->leftJoin('product_variant_translations as pvt', function ($join) use ($locale): void {
                $join->on('pvt.variant_id', '=', 'pv.id')->where('pvt.locale', '=', $locale);
            })
            ->where('ib.tenant_id', $tenantId)
            ->where('p.tenant_id', $tenantId)
            ->where('p.vendor_id', $vendorId)
            ->whereNotNull('ib.low_stock_threshold')
            ->whereRaw('(ib.on_hand - ib.reserved) <= ib.low_stock_threshold')
            ->orderByRaw('(ib.on_hand - ib.reserved) asc')
            ->limit(8)
            ->get([
                'ib.variant_id', 'pv.product_id', 'pv.sku', 'pt.name as product_name',
                'pvt.name as variant_name', 'ib.on_hand', 'ib.reserved', 'ib.low_stock_threshold',
            ]);

        return ['items' => $rows->map(fn ($row): array => [
            'variant_id' => (int) $row->variant_id,
            'product_id' => (int) $row->product_id,
            'product_name' => $row->product_name === null ? null : (string) $row->product_name,
            'variant_name' => $row->variant_name === null ? null : (string) $row->variant_name,
            'sku' => $row->sku === null ? null : (string) $row->sku,
            'on_hand' => (int) $row->on_hand,
            'reserved' => (int) $row->reserved,
            'available' => (int) $row->on_hand - (int) $row->reserved,
            'low_stock_threshold' => (int) $row->low_stock_threshold,
        ])->values()->all()];
    }

    public function platformMetrics(string $period, ?int $tenantId = null): array
    {
        // Platform-wide by default: this method is reachable only from the
        // admin dashboard surface. An optional `$tenantId` (a plain admin
        // filter, never a resolved context) narrows every tenant-owned figure
        // to one store; global counters answer for that tenant's slice.
        $from = $this->periodStart($period);
        $scope = $this->tenantScope($tenantId);

        return [
            'revenue' => $this->money(DB::table('payments')->tap($scope)->where('status', PaymentStatusCode::PAID->value)->where('paid_at', '>=', $from)->sum('amount')),
            'orders' => DB::table('orders')->tap($scope)->where('created_at', '>=', $from)->count(),
            'tenants' => DB::table('tenants')->when($tenantId, fn ($q, $id) => $q->where('id', $id))->count(),
            'vendors' => $tenantId === null
                ? DB::table('vendors')->count()
                : DB::table('tenant_vendors')->where('tenant_id', $tenantId)->distinct()->count('vendor_id'),
            'failed_payments' => DB::table('payments')->tap($scope)->where('status', PaymentStatusCode::FAILED->value)->where('created_at', '>=', $from)->count(),
            'pending_vendor_approvals' => DB::table('tenant_vendors')->tap($scope)->where('status', 1)->count(),
            'open_support_tickets' => DB::table('support_tickets')->tap($scope)->whereIn('status', SupportTicketStatus::openValues())->count(),
        ];
    }

    // -----------------------------------------------------------------
    // Composite admin widgets (2026-09-11). Platform-wide by default and
    // reachable only from the admin dashboard surface; each accepts the same
    // optional `$tenantId` admin filter as platformMetrics(). Money stays a
    // bcmath 2dp string end-to-end; every other figure is an integer count.
    // -----------------------------------------------------------------

    /**
     * Orders placed and paid revenue per bucket across the period: hourly
     * buckets for `today`, daily buckets otherwise. Empty buckets are zero
     * filled so the chart never has to guess the axis.
     */
    public function platformOrdersTrend(string $period, ?int $tenantId = null): array
    {
        $from = $this->periodStart($period);
        $hourly = $period === 'today';
        $format = $hourly ? 'Y-m-d H:00' : 'Y-m-d';

        $orders = DB::table('orders')
            ->selectRaw($this->bucketExpression('created_at', $hourly).' as bucket, COUNT(*) as orders')
            ->tap($this->tenantScope($tenantId))
            ->where('created_at', '>=', $from)
            ->groupBy('bucket')
            ->pluck('orders', 'bucket');

        $revenue = DB::table('payments')
            ->selectRaw($this->bucketExpression('paid_at', $hourly).' as bucket, SUM(amount) as revenue')
            ->tap($this->tenantScope($tenantId))
            ->where('status', PaymentStatusCode::PAID->value)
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
    public function platformOrdersByStatus(string $period, ?int $tenantId = null): array
    {
        $rows = DB::table('orders')
            ->selectRaw('status, COUNT(*) as count')
            ->tap($this->tenantScope($tenantId))
            ->where('created_at', '>=', $this->periodStart($period))
            ->groupBy('status')
            ->orderByDesc('count')
            ->get();

        return ['items' => $rows->map(fn ($row): array => ['status' => OrderStatusCode::from((int) $row->status)->wireName(), 'count' => (int) $row->count])->values()->all()];
    }

    /** Payments created in the period, grouped by status, with the money per bucket. */
    public function platformPaymentsByStatus(string $period, ?int $tenantId = null): array
    {
        $rows = DB::table('payments')
            ->selectRaw('status, COUNT(*) as count, SUM(amount) as amount')
            ->tap($this->tenantScope($tenantId))
            ->where('created_at', '>=', $this->periodStart($period))
            ->groupBy('status')
            ->orderByDesc('count')
            ->get();

        return ['items' => $rows->map(fn ($row): array => [
            'status' => PaymentStatusCode::from((int) $row->status)->wireName(),
            'count' => (int) $row->count,
            'amount' => $this->money($row->amount ?? 0),
        ])->values()->all()];
    }

    /** Top five tenants by paid revenue in the period, with their order count. */
    public function platformTopTenants(string $period, ?int $tenantId = null): array
    {
        $from = $this->periodStart($period);
        $rows = DB::table('payments')
            ->selectRaw('tenant_id, SUM(amount) as revenue, COUNT(*) as payments')
            ->tap($this->tenantScope($tenantId))
            ->where('status', PaymentStatusCode::PAID->value)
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
    public function platformTopVendors(string $period, ?int $tenantId = null): array
    {
        $rows = DB::table('orders')
            ->selectRaw('vendor_id, SUM(grand_total) as revenue, COUNT(*) as orders')
            ->tap($this->tenantScope($tenantId))
            ->whereNotNull('vendor_id')
            ->where('payment_status', PaymentStatusCode::PAID->value)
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
    public function platformRecentOrders(string $period, ?int $tenantId = null): array
    {
        $rows = DB::table('orders as o')
            ->leftJoin('users as u', 'u.id', '=', 'o.user_id')
            ->select('o.id', 'o.order_number', 'o.tenant_id', 'o.vendor_id', 'o.status', 'o.payment_status', 'o.grand_total', 'o.created_at', 'u.name as customer')
            ->tap($this->tenantScope($tenantId, 'o.tenant_id'))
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
            'status' => OrderStatusCode::from((int) $row->status)->wireName(),
            'payment_status' => PaymentStatusCode::from((int) $row->payment_status)->wireName(),
            'grand_total' => $this->money($row->grand_total ?? 0),
            'created_at' => $row->created_at ? Carbon::parse($row->created_at)->toIso8601String() : null,
        ])->values()->all()];
    }

    /** Catalog health, independent of the period. Status ints are ProductStatus / ReviewStatus. */
    public function platformCatalog(string $period, ?int $tenantId = null): array
    {
        $scope = $this->tenantScope($tenantId);

        return [
            'products' => DB::table('products')->tap($scope)->count(),
            'active_products' => DB::table('products')->tap($scope)->where('status', 2)->count(),
            'products_under_review' => DB::table('products')->tap($scope)->where('status', 5)->count(),
            'categories' => DB::table('categories')->tap($scope)->count(),
            'brands' => DB::table('brands')->tap($scope)->count(),
            'pending_reviews' => DB::table('reviews')->tap($scope)->where('status', 1)->count(),
        ];
    }

    /** Customer and marketplace population counters; `new_users` honours the period. */
    public function platformCustomers(string $period, ?int $tenantId = null): array
    {
        $scope = $this->tenantScope($tenantId);

        return [
            'users' => $tenantId === null ? DB::table('users')->where('is_guest', 0)->count() : DB::table('tenant_customers')->where('tenant_id', $tenantId)->count(),
            'new_users' => $tenantId === null
                ? DB::table('users')->where('is_guest', 0)->where('created_at', '>=', $this->periodStart($period))->count()
                : DB::table('tenant_customers')->where('tenant_id', $tenantId)->where('created_at', '>=', $this->periodStart($period))->count(),
            'first_registration_customers' => DB::table('users')->where('is_guest', 0)->tap($scope)->count(),
            'active_tenants' => DB::table('tenants')->when($tenantId, fn ($q, $id) => $q->where('id', $id))->where('is_active', 1)->count(),
            'active_vendors' => $tenantId === null
                ? DB::table('vendors')->where('is_active', 1)->count()
                : DB::table('vendors as v')->join('tenant_vendors as tv', 'tv.vendor_id', '=', 'v.id')
                    ->where('tv.tenant_id', $tenantId)->where('tv.status', 2)->where('v.is_active', 1)
                    ->distinct()->count('v.id'),
            'approved_vendor_links' => DB::table('tenant_vendors')->tap($scope)->where('status', 2)->count(),
            'pending_vendor_approvals' => DB::table('tenant_vendors')->tap($scope)->where('status', 1)->count(),
        ];
    }

    /**
     * The one tenant-scoping mechanism for admin widgets: the same explicit
     * `where('tenant_id', ...)` predicate the tenant-surface queries use, made
     * optional. A null id leaves the query platform-wide.
     *
     * @return callable(Builder): void
     */
    private function tenantScope(?int $tenantId, string $column = 'tenant_id'): callable
    {
        return static function ($query) use ($tenantId, $column): void {
            if ($tenantId !== null) {
                $query->where($column, $tenantId);
            }
        };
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
