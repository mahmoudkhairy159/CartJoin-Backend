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
