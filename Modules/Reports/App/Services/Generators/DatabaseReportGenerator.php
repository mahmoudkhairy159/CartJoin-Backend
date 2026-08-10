<?php

declare(strict_types=1);

namespace Modules\Reports\App\Services\Generators;

use Illuminate\Support\Facades\DB;
use Modules\Reports\App\Contracts\ReportGeneratorInterface;

class DatabaseReportGenerator implements ReportGeneratorInterface
{
    // A null tenant is intentional only for the permission-gated platform
    // report surface; tenant and vendor callers always supply tenant_id.
    public function __construct(private readonly string $reportKey) {}

    public function key(): string
    {
        return $this->reportKey;
    }

    public function generate(?int $tenantId, ?int $vendorId, string $periodStart, string $periodEnd): array
    {
        $scope = static function ($query, string $column = 'tenant_id') use ($tenantId): void {
            if ($tenantId !== null) {
                $query->where($column, $tenantId);
            }
        };

        return match ($this->reportKey) {
            'revenue' => $this->revenue($tenantId, $vendorId, $periodStart, $periodEnd),
            'orders' => $this->orders($tenantId, $vendorId, $periodStart, $periodEnd),
            'inventory' => $this->inventory($tenantId, $vendorId),
            'coupons' => $this->coupons($tenantId, $periodStart, $periodEnd),
            'payments' => $this->payments($tenantId, $periodStart, $periodEnd),
            'shipping' => $this->shipping($tenantId, $periodStart, $periodEnd),
            'products' => $this->products($tenantId, $vendorId, $periodStart, $periodEnd),
            'users' => $this->users($tenantId, $periodStart, $periodEnd),
            default => [],
        };
    }

    private function revenue(?int $tenantId, ?int $vendorId, string $start, string $end): array
    {
        $query = DB::table('payments as p')->where('p.status', 'paid')->whereBetween(DB::raw('DATE(p.paid_at)'), [$start, $end]);
        if ($tenantId !== null) {
            $query->where('p.tenant_id', $tenantId);
        }
        if ($vendorId !== null) {
            $query->join('orders as o', 'o.id', '=', 'p.order_id')->join('order_items as oi', 'oi.order_id', '=', 'o.id')->join('products as pr', 'pr.id', '=', 'oi.product_id')->where('pr.vendor_id', $vendorId)->distinct('p.id');
        }
        $total = (string) $query->sum('p.amount');

        return ['paid_total' => bcadd($total, '0', 2), 'payment_count' => $query->count('p.id')];
    }

    private function orders(?int $tenantId, ?int $vendorId, string $start, string $end): array
    {
        $query = DB::table('orders as o')->whereBetween(DB::raw('DATE(COALESCE(o.placed_at, o.created_at))'), [$start, $end]);
        if ($tenantId !== null) {
            $query->where('o.tenant_id', $tenantId);
        }
        if ($vendorId !== null) {
            $query->join('order_items as oi', 'oi.order_id', '=', 'o.id')->join('products as p', 'p.id', '=', 'oi.product_id')->where('p.vendor_id', $vendorId);
        }

        return ['order_count' => $query->distinct('o.id')->count('o.id'), 'by_status' => $query->select('o.status', DB::raw('COUNT(DISTINCT o.id) as total'))->groupBy('o.status')->pluck('total', 'o.status')->all()];
    }

    private function inventory(?int $tenantId, ?int $vendorId): array
    {
        $query = DB::table('inventory_balances as b');
        if ($tenantId !== null) {
            $query->where('b.tenant_id', $tenantId);
        }
        if ($vendorId !== null) {
            $query->join('product_variants as v', 'v.id', '=', 'b.variant_id')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.vendor_id', $vendorId);
        }

        return ['on_hand' => (int) $query->sum('b.on_hand'), 'reserved' => (int) $query->sum('b.reserved'), 'low_stock' => (clone $query)->whereNotNull('b.low_stock_threshold')->whereRaw('(b.on_hand - b.reserved) <= b.low_stock_threshold')->count(), 'out_of_stock' => (clone $query)->whereRaw('(b.on_hand - b.reserved) <= 0')->count()];
    }

    private function coupons(?int $tenantId, string $start, string $end): array
    {
        $query = DB::table('coupon_redemptions')->where('status', 'confirmed')->whereBetween(DB::raw('DATE(created_at)'), [$start, $end]);
        if ($tenantId !== null) {
            $query->where('tenant_id', $tenantId);
        }

        return ['redemption_count' => $query->count(), 'discount_total' => bcadd((string) $query->sum('discount_amount'), '0', 2)];
    }

    private function payments(?int $tenantId, string $start, string $end): array
    {
        $query = DB::table('payments')->whereBetween(DB::raw('DATE(created_at)'), [$start, $end]);
        if ($tenantId !== null) {
            $query->where('tenant_id', $tenantId);
        }

        return ['by_status' => $query->select('status', DB::raw('COUNT(*) as total'))->groupBy('status')->pluck('total', 'status')->all(), 'by_provider' => (clone $query)->select('provider', DB::raw('COUNT(*) as total'))->groupBy('provider')->pluck('total', 'provider')->all()];
    }

    private function shipping(?int $tenantId, string $start, string $end): array
    {
        $query = DB::table('shipments')->whereBetween(DB::raw('DATE(created_at)'), [$start, $end]);
        if ($tenantId !== null) {
            $query->where('tenant_id', $tenantId);
        }

        return ['shipment_count' => $query->count(), 'by_status' => $query->select('status', DB::raw('COUNT(*) as total'))->groupBy('status')->pluck('total', 'status')->all()];
    }

    private function products(?int $tenantId, ?int $vendorId, string $start, string $end): array
    {
        $query = DB::table('order_items as oi')->join('orders as o', 'o.id', '=', 'oi.order_id')->whereBetween(DB::raw('DATE(COALESCE(o.placed_at, o.created_at))'), [$start, $end]);
        if ($tenantId !== null) {
            $query->where('oi.tenant_id', $tenantId);
        }
        if ($vendorId !== null) {
            $query->join('products as p', 'p.id', '=', 'oi.product_id')->where('p.vendor_id', $vendorId);
        }

        return ['top_products' => $query->select('oi.product_id', 'oi.product_name', DB::raw('SUM(oi.quantity) as quantity'), DB::raw('SUM(oi.line_total) as revenue'))->groupBy('oi.product_id', 'oi.product_name')->orderByDesc('revenue')->limit(10)->get()->map(fn ($row): array => ['product_id' => $row->product_id, 'name' => $row->product_name, 'quantity' => (int) $row->quantity, 'revenue' => bcadd((string) $row->revenue, '0', 2)])->all()];
    }

    private function users(?int $tenantId, string $start, string $end): array
    {
        $query = DB::table('users')->whereBetween(DB::raw('DATE(created_at)'), [$start, $end]);
        if ($tenantId !== null) {
            $query->where('tenant_id', $tenantId);
        }

        return ['new_users' => $query->count()];
    }
}
