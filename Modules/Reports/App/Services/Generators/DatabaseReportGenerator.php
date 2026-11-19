<?php

declare(strict_types=1);

namespace Modules\Reports\App\Services\Generators;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Commission\App\Enums\CommissionAdjustmentType;
use Modules\Commission\App\Enums\CommissionStatus;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Refund\App\Enums\RefundDestination;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Reports\App\Contracts\ReportGeneratorInterface;

class DatabaseReportGenerator implements ReportGeneratorInterface
{
    /**
     * Order payment statuses that represent captured money. Refunds are
     * reported separately from the refund ledger, so partially/fully refunded
     * orders still count toward gross.
     */
    private const CAPTURED_PAYMENT_STATUSES = [PaymentStatusCode::PAID->value, PaymentStatusCode::PARTIAL_REFUND->value, PaymentStatusCode::REFUNDED->value];

    // A null tenant is intentional only for the permission-gated platform
    // report surface; tenant and vendor callers always supply tenant_id.
    public function __construct(private readonly string $reportKey) {}

    public function key(): string
    {
        return $this->reportKey;
    }

    public function generate(?int $tenantId, ?int $vendorId, string $periodStart, string $periodEnd): array
    {
        return match ($this->reportKey) {
            'revenue' => $this->revenue($tenantId, $vendorId, $periodStart, $periodEnd),
            'orders' => $this->orders($tenantId, $vendorId, $periodStart, $periodEnd),
            'inventory' => $this->inventory($tenantId, $vendorId),
            'coupons' => $this->coupons($tenantId, $vendorId, $periodStart, $periodEnd),
            'payments' => $this->payments($tenantId, $vendorId, $periodStart, $periodEnd),
            'shipping' => $this->shipping($tenantId, $vendorId, $periodStart, $periodEnd),
            'products' => $this->products($tenantId, $vendorId, $periodStart, $periodEnd),
            'users' => $this->users($tenantId, $vendorId, $periodStart, $periodEnd),
            'refunds' => $this->refunds($tenantId, $vendorId, $periodStart, $periodEnd),
            'profit' => $this->profit($tenantId, $vendorId, $periodStart, $periodEnd),
            default => [],
        };
    }

    // ---------------------------------------------------------------------
    // Revenue
    // ---------------------------------------------------------------------

    private function revenue(?int $tenantId, ?int $vendorId, string $start, string $end): array
    {
        $refundedTotal = $this->succeededRefundsQuery($tenantId, $vendorId, $start, $end)->selectRaw('COALESCE(SUM(r.amount), 0) AS refunded_total')->value('refunded_total');
        $refundedTotal = $this->money($refundedTotal);

        if ($vendorId === null) {
            // Tenant / admin scope: the payment ledger is the source of truth.
            // A checkout-originated payment targets the invoice (order_id NULL),
            // so nothing here joins orders.
            $query = DB::table('payments as p')->whereIn('p.status', self::CAPTURED_PAYMENT_STATUSES);
            $this->inRange($query, 'p.paid_at', $start, $end);
            $this->scopeTenant($query, 'p.tenant_id', $tenantId);
            $row = $query->selectRaw('COALESCE(SUM(p.amount), 0) AS paid_total, COUNT(p.id) AS payment_count')->first();
            $paidTotal = $this->money($row?->paid_total);

            return [
                'paid_total' => $paidTotal,
                'refunded_total' => $refundedTotal,
                'net_revenue' => bcsub($paidTotal, $refundedTotal, 2),
                'payment_count' => (int) ($row?->payment_count ?? 0),
            ];
        }

        // Vendor scope: revenue is defined at the order level. Orders are
        // single-vendor by construction (079); the EXISTS keeps a historical
        // multi-vendor order counted exactly once.
        $query = $this->capturedOrdersQuery($tenantId, $vendorId, $start, $end);
        $row = $query->selectRaw('COALESCE(SUM(o.grand_total), 0) AS paid_total, COUNT(o.id) AS order_count')->first();
        $paidTotal = $this->money($row?->paid_total);

        return [
            'paid_total' => $paidTotal,
            'refunded_total' => $refundedTotal,
            'net_revenue' => bcsub($paidTotal, $refundedTotal, 2),
            'order_count' => (int) ($row?->order_count ?? 0),
        ];
    }

    // ---------------------------------------------------------------------
    // Orders
    // ---------------------------------------------------------------------

    private function orders(?int $tenantId, ?int $vendorId, string $start, string $end): array
    {
        $query = DB::table('orders as o');
        $this->inRangeRaw($query, 'COALESCE(o.placed_at, o.created_at)', $start, $end);
        $this->scopeTenant($query, 'o.tenant_id', $tenantId);
        $this->scopeVendorOrders($query, 'o.id', $vendorId);

        $byStatus = $query->select('o.status', DB::raw('COUNT(o.id) AS total'))->groupBy('o.status')->pluck('total', 'o.status')->mapWithKeys(static fn ($total, $code): array => [OrderStatusCode::from((int) $code)->wireName() => (int) $total])->all();

        return ['order_count' => array_sum($byStatus), 'by_status' => $byStatus];
    }

    // ---------------------------------------------------------------------
    // Inventory
    // ---------------------------------------------------------------------

    private function inventory(?int $tenantId, ?int $vendorId): array
    {
        $query = DB::table('inventory_balances as b');
        $this->scopeTenant($query, 'b.tenant_id', $tenantId);
        if ($vendorId !== null) {
            $query->join('product_variants as v', 'v.id', '=', 'b.variant_id')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.vendor_id', $vendorId);
        }

        return ['on_hand' => (int) $query->sum('b.on_hand'), 'reserved' => (int) $query->sum('b.reserved'), 'low_stock' => (clone $query)->whereNotNull('b.low_stock_threshold')->whereRaw('(b.on_hand - b.reserved) <= b.low_stock_threshold')->count(), 'out_of_stock' => (clone $query)->whereRaw('(b.on_hand - b.reserved) <= 0')->count()];
    }

    // ---------------------------------------------------------------------
    // Coupons / payments / shipping / users
    // ---------------------------------------------------------------------

    private function coupons(?int $tenantId, ?int $vendorId, string $start, string $end): array
    {
        $query = DB::table('coupon_redemptions')->where('status', 'confirmed');
        $this->inRange($query, 'created_at', $start, $end);
        $this->scopeTenant($query, 'tenant_id', $tenantId);
        // coupon_redemptions.order_id is nullable (cart-stage redemptions
        // never reach checkout) — the vendor EXISTS naturally excludes those,
        // same as refunds()/scopeVendorOrders().
        $this->scopeVendorOrders($query, 'order_id', $vendorId);
        $row = $query->selectRaw('COUNT(*) AS redemption_count, COALESCE(SUM(discount_amount), 0) AS discount_total')->first();

        return ['redemption_count' => (int) ($row?->redemption_count ?? 0), 'discount_total' => $this->money($row?->discount_total)];
    }

    private function payments(?int $tenantId, ?int $vendorId, string $start, string $end): array
    {
        $query = DB::table('payments');
        $this->inRange($query, 'created_at', $start, $end);
        $this->scopeTenant($query, 'tenant_id', $tenantId);
        $this->scopeVendorPayments($query, $vendorId);

        return ['by_status' => (clone $query)->select('status', DB::raw('COUNT(*) as total'))->groupBy('status')->pluck('total', 'status')->mapWithKeys(static fn ($total, $code): array => [PaymentStatusCode::from((int) $code)->wireName() => (int) $total])->all(), 'by_provider' => (clone $query)->select('provider', DB::raw('COUNT(*) as total'))->groupBy('provider')->pluck('total', 'provider')->all()];
    }

    private function shipping(?int $tenantId, ?int $vendorId, string $start, string $end): array
    {
        $query = DB::table('shipments');
        $this->inRange($query, 'created_at', $start, $end);
        $this->scopeTenant($query, 'tenant_id', $tenantId);
        if ($vendorId !== null) {
            // shipments.vendor_id is a direct (soft-ref) column, unlike the
            // other three report types here — no EXISTS join needed.
            $query->where('vendor_id', $vendorId);
        }
        $byStatus = $query->select('status', DB::raw('COUNT(*) as total'))->groupBy('status')->pluck('total', 'status')->map(static fn ($total): int => (int) $total)->all();

        return ['shipment_count' => array_sum($byStatus), 'by_status' => $byStatus];
    }

    private function users(?int $tenantId, ?int $vendorId, string $start, string $end): array
    {
        $query = DB::table('users')->where('is_guest', 0);
        if ($tenantId !== null) {
            $query->whereExists(fn ($q) => $q->selectRaw('1')->from('tenant_customers as tc')
                ->whereColumn('tc.user_id', 'users.id')->where('tc.tenant_id', $tenantId)
                ->whereBetween('tc.created_at', [$start, $end]));
        } else {
            $this->inRange($query, 'created_at', $start, $end);
        }
        if ($vendorId !== null) {
            // users carries no vendor relationship at all. "New users" for a
            // vendor is defined as accounts created in the period that have
            // placed at least one order with this vendor (i.e. customers the
            // vendor can be credited with acquiring), via orders.user_id +
            // orders.vendor_id. Flagged as a product-semantics assumption —
            // confirm with product before relying on this for anything
            // vendor-facing beyond a rough acquisition signal.
            $query->whereExists(function (Builder $sub) use ($vendorId, $tenantId): void {
                $sub->selectRaw('1')->from('orders as vo')->whereColumn('vo.user_id', 'users.id')->where('vo.vendor_id', $vendorId)->when($tenantId !== null, fn ($q) => $q->where('vo.tenant_id', $tenantId));
            });
        }

        return ['new_users' => $query->count()];
    }

    // ---------------------------------------------------------------------
    // Products
    // ---------------------------------------------------------------------

    private function products(?int $tenantId, ?int $vendorId, string $start, string $end): array
    {
        $query = DB::table('order_items as oi')->join('orders as o', 'o.id', '=', 'oi.order_id');
        $this->inRangeRaw($query, 'COALESCE(o.placed_at, o.created_at)', $start, $end);
        $this->scopeTenant($query, 'oi.tenant_id', $tenantId);
        if ($vendorId !== null) {
            // AUTH-001: ownership is the frozen order_items.vendor_id snapshot,
            // never the mutable/deletable products row.
            $query->where('oi.vendor_id', $vendorId);
        }

        $rows = $query
            ->select('oi.product_id', 'oi.product_name', DB::raw('SUM(oi.quantity) AS quantity'), DB::raw('SUM(oi.line_total - oi.refunded_amount) AS revenue'), DB::raw('SUM(oi.refunded_amount) AS refunded'))
            ->groupBy('oi.product_id', 'oi.product_name')
            ->orderByDesc('revenue')
            ->limit(10)
            ->get();

        return ['top_products' => $rows->map(fn ($row): array => ['product_id' => $row->product_id, 'name' => $row->product_name, 'quantity' => (int) $row->quantity, 'revenue' => $this->money($row->revenue), 'refunded' => $this->money($row->refunded)])->all()];
    }

    // ---------------------------------------------------------------------
    // Refunds
    // ---------------------------------------------------------------------

    private function refunds(?int $tenantId, ?int $vendorId, string $start, string $end): array
    {
        // Population: refunds raised in the period (created_at). Money that
        // actually left the business is measured on settlement (see
        // succeededRefundsQuery) so it reconciles with revenue/profit.
        $population = DB::table('refunds as r');
        $this->inRange($population, 'r.created_at', $start, $end);
        $this->scopeTenant($population, 'r.tenant_id', $tenantId);
        $this->scopeVendorOrders($population, 'r.order_id', $vendorId);

        $byStatusRows = (clone $population)->select('r.status', DB::raw('COUNT(r.id) AS total'), DB::raw('COALESCE(SUM(r.amount), 0) AS amount'))->groupBy('r.status')->get();
        $byStatus = [];
        $pendingTotal = '0.00';
        $refundCount = 0;
        foreach ($byStatusRows as $row) {
            $status = (int) $row->status;
            $byStatus[$this->enumKey(RefundStatus::tryFrom($status)?->name, $status)] = (int) $row->total;
            $refundCount += (int) $row->total;
            if (in_array($status, [RefundStatus::PENDING->value, RefundStatus::MANUAL_PENDING->value], true)) {
                $pendingTotal = bcadd($pendingTotal, $this->money($row->amount), 2);
            }
        }

        $byDestination = [];
        foreach ((clone $population)->select('r.destination', DB::raw('COUNT(r.id) AS total'))->groupBy('r.destination')->get() as $row) {
            $destination = (int) $row->destination;
            $byDestination[$this->enumKey(RefundDestination::tryFrom($destination)?->name, $destination)] = (int) $row->total;
        }

        $refundedTotal = $this->money($this->succeededRefundsQuery($tenantId, $vendorId, $start, $end)->selectRaw('COALESCE(SUM(r.amount), 0) AS refunded_total')->value('refunded_total'));

        $creditNotes = DB::table('credit_notes as cn');
        $this->inRange($creditNotes, 'cn.issued_at', $start, $end);
        $this->scopeTenant($creditNotes, 'cn.tenant_id', $tenantId);
        if ($vendorId !== null) {
            $creditNotes->whereExists(function (Builder $sub) use ($vendorId): void {
                $sub->selectRaw('1')
                    ->from('refunds as cr')
                    ->join('order_items as coi', 'coi.order_id', '=', 'cr.order_id')
                    ->whereColumn('cr.id', 'cn.refund_id')
                    ->where('coi.vendor_id', $vendorId);
            });
        }
        $creditNoteRow = $creditNotes->selectRaw('COUNT(cn.id) AS credit_note_count, COALESCE(SUM(cn.grand_total), 0) AS credit_note_total')->first();

        return [
            'refund_count' => $refundCount,
            'by_status' => $byStatus,
            'by_destination' => $byDestination,
            'refunded_total' => $refundedTotal,
            'pending_total' => $pendingTotal,
            'credit_note_count' => (int) ($creditNoteRow?->credit_note_count ?? 0),
            'credit_note_total' => $this->money($creditNoteRow?->credit_note_total),
        ];
    }

    // ---------------------------------------------------------------------
    // Profit (period P&L from the ledgers)
    // ---------------------------------------------------------------------

    private function profit(?int $tenantId, ?int $vendorId, string $start, string $end): array
    {
        $orderRow = $this->capturedOrdersQuery($tenantId, $vendorId, $start, $end)
            ->selectRaw('COALESCE(SUM(o.grand_total), 0) AS gross_sales, COALESCE(SUM(o.discount_total), 0) AS discounts, COALESCE(SUM(o.tax_total), 0) AS tax_collected, COALESCE(SUM(o.shipping_total), 0) AS shipping_collected, COUNT(o.id) AS order_count')
            ->first();

        $refundRow = $this->succeededRefundsQuery($tenantId, $vendorId, $start, $end)
            ->selectRaw('COALESCE(SUM(r.amount), 0) AS refunds, COUNT(r.id) AS refund_count')
            ->first();

        $hasAvailability = Schema::hasColumn('order_item_commissions', 'available_at');
        // AVAILABLE/SETTLED are compatible retained ledger states. A reversal
        // can precede funding, so REVERSED alone is never evidence of earned fees.
        $eligible = static function (Builder $query, string $alias) use ($hasAvailability): void {
            $query->where(function (Builder $states) use ($alias, $hasAvailability): void {
                $states->whereIn($alias.'.status', [CommissionStatus::AVAILABLE->value, CommissionStatus::SETTLED->value])
                    ->orWhere(function (Builder $reversed) use ($alias, $hasAvailability): void {
                        $reversed->where($alias.'.status', CommissionStatus::REVERSED->value)
                            ->where(function (Builder $proof) use ($alias, $hasAvailability): void {
                                $proof->whereNotNull($alias.'.settled_at');
                                if ($hasAvailability) {
                                    $proof->orWhereNotNull($alias.'.available_at');
                                }
                            });
                    });
            });
        };
        $commissions = DB::table('order_item_commissions as oic');
        $this->inRangeRaw($commissions, $hasAvailability ? 'COALESCE(oic.available_at, oic.created_at)' : 'oic.created_at', $start, $end);
        $this->scopeTenant($commissions, 'oic.tenant_id', $tenantId);
        if ($vendorId !== null) {
            $commissions->where('oic.vendor_id', $vendorId);
        }
        $eligible($commissions, 'oic');
        $commissionRow = $commissions->selectRaw(
            'COALESCE(SUM(oic.commission_amount), 0) AS earned, COALESCE(SUM(CASE WHEN oic.status = ? THEN oic.commission_amount ELSE 0 END), 0) AS reversed',
            [CommissionStatus::REVERSED->value],
        )->first();

        $adjustments = DB::table('commission_adjustments as ca')
            ->join('order_item_commissions as original', function ($join): void {
                foreach (['id' => 'order_item_commission_id', 'tenant_id' => 'tenant_id', 'vendor_id' => 'vendor_id',
                    'currency_id' => 'currency_id', 'order_id' => 'order_id', 'order_item_id' => 'order_item_id'] as $original => $adjustment) {
                    $join->on('original.'.$original, '=', 'ca.'.$adjustment);
                }
            })
            ->whereIn('ca.type', [CommissionAdjustmentType::REFUND->value, CommissionAdjustmentType::RETURN->value])
            ->where('ca.amount', '<', 0)
            ->whereExists(function (Builder $refund): void {
                $refund->selectRaw('1')->from('refunds as fee_refund')
                    ->whereColumn('fee_refund.id', 'ca.refund_id')->whereColumn('fee_refund.tenant_id', 'ca.tenant_id')
                    ->whereColumn('fee_refund.order_id', 'ca.order_id')->whereColumn('fee_refund.currency_id', 'ca.currency_id')
                    ->where('fee_refund.status', RefundStatus::SUCCEEDED->value);
            });
        $eligible($adjustments, 'original');
        // A fee reversal recorded before funding is recognized with the fee,
        // never in a closed earlier window where the original was not yet earned.
        $reversalDate = $hasAvailability
            ? 'CASE WHEN original.available_at IS NOT NULL AND original.available_at > ca.created_at THEN original.available_at ELSE ca.created_at END'
            : 'ca.created_at';
        $this->inRangeRaw($adjustments, $reversalDate, $start, $end);
        $this->scopeTenant($adjustments, 'ca.tenant_id', $tenantId);
        if ($vendorId !== null) {
            $adjustments->where('ca.vendor_id', $vendorId);
        }
        $adjustmentTotal = $this->money($adjustments->selectRaw('COALESCE(SUM(ca.amount), 0) AS total')->value('total'));

        $manual = DB::table('commission_adjustments as ca')
            ->whereIn('ca.type', [CommissionAdjustmentType::CORRECTION->value, CommissionAdjustmentType::GOODWILL->value, CommissionAdjustmentType::MANUAL->value]);
        $this->inRange($manual, 'ca.created_at', $start, $end);
        $this->scopeTenant($manual, 'ca.tenant_id', $tenantId);
        if ($vendorId !== null) {
            $manual->where('ca.vendor_id', $vendorId);
        }
        $manualRow = $manual->selectRaw('COALESCE(SUM(ca.amount), 0) AS total, COUNT(ca.id) AS adjustment_count')->first();
        $manualTotal = $this->money($manualRow?->total);
        $manualCount = (int) ($manualRow?->adjustment_count ?? 0);

        $grossSales = $this->money($orderRow?->gross_sales);
        $refunds = $this->money($refundRow?->refunds);
        $netSales = bcsub($grossSales, $refunds, 2);
        $commissionEarned = $this->money($commissionRow?->earned);
        $commissionReversed = $this->money($commissionRow?->reversed);
        // Original eligible fees plus their automatic negative reversals exactly once.
        // Signed manual vendor balance effects are not platform fees or profit.
        $netCommission = bcadd($commissionEarned, $adjustmentTotal, 2);
        $orderCount = (int) ($orderRow?->order_count ?? 0);
        $refundCount = (int) ($refundRow?->refund_count ?? 0);

        if ($vendorId !== null) {
            return [
                'gross_sales' => $grossSales,
                'refunds' => $refunds,
                'net_sales' => $netSales,
                'commission_charged' => $netCommission,
                'vendor_earnings' => bcsub($netSales, $netCommission, 2),
                'manual_vendor_adjustments' => $manualTotal,
                'manual_vendor_adjustment_count' => $manualCount,
                'order_count' => $orderCount,
                'refund_count' => $refundCount,
            ];
        }

        // First-party (tenant-owned) catalog: order items with no vendor
        // snapshot on the captured orders, net of their refunded amount.
        $firstParty = DB::table('order_items as oi')->whereNull('oi.vendor_id')->whereExists(function (Builder $sub) use ($tenantId, $start, $end): void {
            $sub->selectRaw('1')->from('orders as o')->whereColumn('o.id', 'oi.order_id')->whereIn('o.payment_status', self::CAPTURED_PAYMENT_STATUSES);
            $this->inRange($sub, 'o.paid_at', $start, $end);
            $this->scopeTenant($sub, 'o.tenant_id', $tenantId);
        });
        $this->scopeTenant($firstParty, 'oi.tenant_id', $tenantId);
        $firstPartySales = $this->money($firstParty->selectRaw('COALESCE(SUM(oi.line_total - oi.refunded_amount), 0) AS total')->value('total'));

        return [
            'gross_sales' => $grossSales,
            'refunds' => $refunds,
            'net_sales' => $netSales,
            'discounts' => $this->money($orderRow?->discounts),
            'tax_collected' => $this->money($orderRow?->tax_collected),
            'shipping_collected' => $this->money($orderRow?->shipping_collected),
            'commission_earned' => $commissionEarned,
            'commission_reversed' => $commissionReversed,
            'commission_adjustments' => $adjustmentTotal,
            'manual_vendor_adjustments' => $manualTotal,
            'manual_vendor_adjustment_count' => $manualCount,
            'net_commission' => $netCommission,
            'vendor_payable' => bcsub($netSales, $netCommission, 2),
            'platform_profit' => $netCommission,
            'first_party_sales' => $firstPartySales,
            'tenant_profit' => bcadd($netCommission, $firstPartySales, 2),
            'order_count' => $orderCount,
            'refund_count' => $refundCount,
        ];
    }

    // ---------------------------------------------------------------------
    // Shared query fragments
    // ---------------------------------------------------------------------

    /**
     * Orders whose money was captured in the period (paid_at in range and a
     * captured payment_status), optionally restricted to a vendor via the
     * frozen orders.vendor_id snapshot.
     */
    private function capturedOrdersQuery(?int $tenantId, ?int $vendorId, string $start, string $end): Builder
    {
        $query = DB::table('orders as o')->whereIn('o.payment_status', self::CAPTURED_PAYMENT_STATUSES);
        $this->inRange($query, 'o.paid_at', $start, $end);
        $this->scopeTenant($query, 'o.tenant_id', $tenantId);
        $this->scopeVendorOrders($query, 'o.id', $vendorId);

        return $query;
    }

    /**
     * Succeeded refunds settled in the period. settled_at is the ledger
     * timestamp; updated_at is the fallback for rows settled before the
     * column was populated.
     */
    private function succeededRefundsQuery(?int $tenantId, ?int $vendorId, string $start, string $end): Builder
    {
        $query = DB::table('refunds as r')->where('r.status', RefundStatus::SUCCEEDED->value);
        $this->inRangeRaw($query, 'COALESCE(r.settled_at, r.updated_at)', $start, $end);
        $this->scopeTenant($query, 'r.tenant_id', $tenantId);
        $this->scopeVendorOrders($query, 'r.order_id', $vendorId);

        return $query;
    }

    private function scopeTenant(Builder $query, string $column, ?int $tenantId): void
    {
        if ($tenantId !== null) {
            $query->where($column, $tenantId);
        }
    }

    /**
     * AUTH-001 vendor attribution: an order belongs to a vendor when at least
     * one of its order_items carries that vendor_id snapshot. EXISTS (rather
     * than a join) keeps one row per order regardless of item count.
     */
    private function scopeVendorOrders(Builder $query, string $orderIdColumn, ?int $vendorId): void
    {
        if ($vendorId === null) {
            return;
        }
        // Order-level ownership: checkout creates one order per vendor, so
        // orders.vendor_id is the frozen owner snapshot (AUTH-001).
        $query->whereExists(function (Builder $sub) use ($orderIdColumn, $vendorId): void {
            $sub->selectRaw('1')->from('orders as vo')->whereColumn('vo.id', $orderIdColumn)->where('vo.vendor_id', $vendorId);
        });
    }

    /**
     * Vendor attribution for payments. A checkout-originated payment targets
     * either a single order directly (payments.order_id, pre-079 / single
     * vendor paths) or an umbrella invoice covering N vendor-split orders
     * (payments.invoice_id, 079-multi-vendor-checkout). invoice_items.vendor_id
     * is denormalized at issue time specifically so vendor scoping doesn't
     * need to re-join through products — see its migration. A payment is
     * counted for a vendor if either path attributes it to them; since this
     * report only counts occurrences (no cross-vendor sum), a payment
     * touching multiple vendors correctly appears in each of their reports
     * without double-counting a shared total.
     */
    private function scopeVendorPayments(Builder $query, ?int $vendorId): void
    {
        if ($vendorId === null) {
            return;
        }
        $query->where(function (Builder $outer) use ($vendorId): void {
            $outer->whereExists(function (Builder $sub) use ($vendorId): void {
                $sub->selectRaw('1')->from('orders as vo')->whereColumn('vo.id', 'payments.order_id')->where('vo.vendor_id', $vendorId);
            })->orWhereExists(function (Builder $sub) use ($vendorId): void {
                $sub->selectRaw('1')->from('invoice_items as vii')->whereColumn('vii.invoice_id', 'payments.invoice_id')->where('vii.vendor_id', $vendorId);
            });
        });
    }

    /**
     * Sargable half-open timestamp range: [start 00:00:00, end + 1 day 00:00:00).
     * Works identically on MySQL and SQLite (no DATE() wrapping).
     */
    private function inRange(Builder $query, string $column, string $start, string $end): void
    {
        [$from, $to] = $this->bounds($start, $end);
        $query->where($column, '>=', $from)->where($column, '<', $to);
    }

    private function inRangeRaw(Builder $query, string $expression, string $start, string $end): void
    {
        [$from, $to] = $this->bounds($start, $end);
        $query->whereRaw("{$expression} >= ?", [$from])->whereRaw("{$expression} < ?", [$to]);
    }

    /** @return array{0: string, 1: string} */
    private function bounds(string $start, string $end): array
    {
        return [
            CarbonImmutable::parse($start)->startOfDay()->format('Y-m-d H:i:s'),
            CarbonImmutable::parse($end)->addDay()->startOfDay()->format('Y-m-d H:i:s'),
        ];
    }

    private function money(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '0.00';
        }
        if (is_float($value)) {
            $value = number_format($value, 4, '.', '');
        }

        return bcadd((string) $value, '0', 2);
    }

    private function enumKey(?string $name, int $fallback): string
    {
        return $name === null ? (string) $fallback : strtolower($name);
    }
}
