<?php

declare(strict_types=1);

namespace Modules\Reports\App\Services\Generators;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Refund\App\Enums\RefundDestination;
use Modules\Refund\App\Enums\RefundFundingRail;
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

    // Funding-rail classification SQL (BE-4 report netting). A refund is an
    // external (card/gateway) rail when its rail says EXTERNAL, or when it
    // predates the rail column (NULL) and went to the original payment.
    // Wallet-destination and GIFT_CARD legs are internal tenders.
    private const EXTERNAL_RAIL_SQL = 'r.funding_rail = '.RefundFundingRail::EXTERNAL->value.' OR (r.funding_rail IS NULL AND (r.destination IS NULL OR r.destination <> '.RefundDestination::WALLET->value.'))';

    private const WALLET_RAIL_SQL = 'r.funding_rail = '.RefundFundingRail::WALLET->value.' OR r.destination = '.RefundDestination::WALLET->value;

    private const GIFT_CARD_RAIL_SQL = 'r.funding_rail = '.RefundFundingRail::GIFT_CARD->value;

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
            'coupons' => (new CouponCampaignReport)->generate($tenantId, $vendorId, $periodStart, $periodEnd),
            'payments' => $this->payments($tenantId, $vendorId, $periodStart, $periodEnd),
            'shipping' => $this->shipping($tenantId, $vendorId, $periodStart, $periodEnd),
            'products' => $this->products($tenantId, $vendorId, $periodStart, $periodEnd),
            'users' => $this->users($tenantId, $vendorId, $periodStart, $periodEnd),
            'refunds' => $this->refunds($tenantId, $vendorId, $periodStart, $periodEnd),
            'profit' => app(ProfitReport::class)->generate($tenantId, $vendorId, $periodStart, $periodEnd),
            default => [],
        };
    }

    // ---------------------------------------------------------------------
    // Revenue
    // ---------------------------------------------------------------------

    private function revenue(?int $tenantId, ?int $vendorId, string $start, string $end): array
    {
        $refundedTotal = $this->succeededRefundsQuery($tenantId, $vendorId, $start, $end)
            ->whereNotExists(fn (Builder $purchase) => $purchase->selectRaw('1')->from('orders as gp')
                ->whereColumn('gp.tenant_id', 'r.tenant_id')->whereColumn('gp.id', 'r.order_id')->where('gp.is_gift_card_purchase', 1))
            ->selectRaw('COALESCE(SUM(r.amount), 0) AS refunded_total')->value('refunded_total');
        $refundedTotal = $this->money($refundedTotal);

        if ($vendorId === null) {
            // The payment ledger supports direct-order and invoice payments.
            // Funding a dedicated gift-card purchase creates a liability.
            $query = DB::table('payments as p')->whereIn('p.status', self::CAPTURED_PAYMENT_STATUSES)
                ->whereNotExists(fn (Builder $purchase) => $purchase->selectRaw('1')->from('orders as gp')
                    ->whereColumn('gp.tenant_id', 'p.tenant_id')->where('gp.is_gift_card_purchase', 1)
                    ->where(fn (Builder $link) => $link->whereColumn('gp.id', 'p.order_id')
                        ->orWhereColumn('gp.invoice_id', 'p.invoice_id')));
            $this->inRange($query, 'p.paid_at', $start, $end, $tenantId);
            $this->scopeTenant($query, 'p.tenant_id', $tenantId);
            $row = $query->selectRaw('COALESCE(SUM(p.amount), 0) AS paid_total, COUNT(p.id) AS payment_count')->first();
            $paidTotal = $this->money($row?->paid_total);

            return [
                'paid_total' => $paidTotal,
                'refunded_total' => $refundedTotal,
                'net_revenue' => bcsub($paidTotal, $refundedTotal, 2),
                'payment_count' => (int) ($row?->payment_count ?? 0),
                'by_currency' => $this->revenueByCurrency($tenantId, null, $start, $end),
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
            'by_currency' => $this->revenueByCurrency($tenantId, $vendorId, $start, $end),
        ];
    }

    /**
     * BE-4 (audit M7): per-currency, per-tender net revenue.
     *
     * The payment ledger holds external tenders only, while refunds carry a
     * funding rail — wallet and gift-card refunds must NOT be netted against
     * card-only captured totals. Net per tender is therefore computed as:
     * gross captured per provider minus refunds per funding rail, grouped by
     * currency. Backward compatibility: the top-level totals above stay
     * exactly as they were; this breakdown is additive.
     *
     * @return list<array<string, mixed>>
     */
    private function revenueByCurrency(?int $tenantId, ?int $vendorId, string $start, string $end): array
    {
        $externalRailSql = '('.self::EXTERNAL_RAIL_SQL.')';
        $walletRailSql = '('.self::WALLET_RAIL_SQL.')';
        $giftCardRailSql = '('.self::GIFT_CARD_RAIL_SQL.')';

        // Gross captured per currency (+ provider) from the payment ledger.
        $captured = DB::table('payments as p')->whereIn('p.status', self::CAPTURED_PAYMENT_STATUSES)
            ->whereNotExists(fn (Builder $purchase) => $purchase->selectRaw('1')->from('orders as gp')
                ->whereColumn('gp.tenant_id', 'p.tenant_id')->where('gp.is_gift_card_purchase', 1)
                ->where(fn (Builder $link) => $link->whereColumn('gp.id', 'p.order_id')
                    ->orWhereColumn('gp.invoice_id', 'p.invoice_id')));
        $this->inRange($captured, 'p.paid_at', $start, $end, $tenantId);
        $this->scopeTenant($captured, 'p.tenant_id', $tenantId);

        $byCurrency = [];
        foreach ($captured->groupBy('p.currency_id')
            ->selectRaw('p.currency_id, COALESCE(SUM(p.amount), 0) AS paid_total, COUNT(p.id) AS payment_count')->get() as $row) {
            $byCurrency[(int) $row->currency_id] = [
                'currency_id' => (int) $row->currency_id,
                'currency_code' => null,
                'paid_total' => $this->money($row->paid_total),
                'payment_count' => (int) $row->payment_count,
                'gross_by_provider' => [],
                'refunded_total' => '0.00',
                'refunded_by_rail' => ['external' => '0.00', 'wallet' => '0.00', 'gift_card' => '0.00'],
                'net_revenue' => '0.00',
                'net_external' => '0.00',
            ];
        }
        foreach ((clone $captured)->groupBy('p.currency_id', 'p.provider')
            ->selectRaw('p.currency_id, p.provider, COALESCE(SUM(p.amount), 0) AS amount')->get() as $row) {
            $currencyId = (int) $row->currency_id;
            $code = is_string($row->provider) ? $row->provider : (string) $row->provider;
            if (isset($byCurrency[$currencyId])) {
                $byCurrency[$currencyId]['gross_by_provider'][$code] = $this->money($row->amount);
            }
        }

        // Succeeded refunds per currency per funding rail. Wallet/gift-card
        // (and wallet-destination) legs are internal tenders and are kept
        // OUT of the external (card) netting.
        $refunds = $this->succeededRefundsQuery($tenantId, $vendorId, $start, $end)
            ->whereNotExists(fn (Builder $purchase) => $purchase->selectRaw('1')->from('orders as gp')
                ->whereColumn('gp.tenant_id', 'r.tenant_id')->whereColumn('gp.id', 'r.order_id')->where('gp.is_gift_card_purchase', 1));
        foreach ($refunds->groupBy('r.currency_id')->selectRaw(
            'r.currency_id, COALESCE(SUM(r.amount), 0) AS refunded_total, '
            ."COALESCE(SUM(CASE WHEN {$externalRailSql} THEN r.amount ELSE 0 END), 0) AS refunded_external, "
            ."COALESCE(SUM(CASE WHEN {$walletRailSql} THEN r.amount ELSE 0 END), 0) AS refunded_wallet, "
            ."COALESCE(SUM(CASE WHEN {$giftCardRailSql} THEN r.amount ELSE 0 END), 0) AS refunded_gift_card"
        )->get() as $row) {
            $currencyId = (int) $row->currency_id;
            $entry = $byCurrency[$currencyId] ?? [
                'currency_id' => $currencyId,
                'currency_code' => null,
                'paid_total' => '0.00',
                'payment_count' => 0,
                'gross_by_provider' => [],
                'refunded_total' => '0.00',
                'refunded_by_rail' => ['external' => '0.00', 'wallet' => '0.00', 'gift_card' => '0.00'],
                'net_revenue' => '0.00',
                'net_external' => '0.00',
            ];
            $entry['refunded_total'] = $this->money($row->refunded_total);
            $entry['refunded_by_rail'] = [
                'external' => $this->money($row->refunded_external),
                'wallet' => $this->money($row->refunded_wallet),
                'gift_card' => $this->money($row->refunded_gift_card),
            ];
            $byCurrency[$currencyId] = $entry;
        }

        if ($byCurrency === []) {
            return [];
        }

        $codes = DB::table('currencies')->whereIn('id', array_keys($byCurrency))->pluck('code', 'id');
        foreach ($byCurrency as $currencyId => $entry) {
            $entry['currency_code'] = $codes->get($currencyId);
            $entry['net_revenue'] = bcsub($entry['paid_total'], $entry['refunded_total'], 2);
            $entry['net_external'] = bcsub($entry['paid_total'], $entry['refunded_by_rail']['external'], 2);
            ksort($entry['gross_by_provider']);
            $byCurrency[$currencyId] = $entry;
        }

        ksort($byCurrency);

        return array_values($byCurrency);
    }

    // ---------------------------------------------------------------------
    // Orders
    // ---------------------------------------------------------------------

    private function orders(?int $tenantId, ?int $vendorId, string $start, string $end): array
    {
        $query = DB::table('orders as o')->whereNull('o.replacement_for_return_id');
        $this->inRangeRaw($query, 'COALESCE(o.placed_at, o.created_at)', $start, $end, $tenantId);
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

    private function payments(?int $tenantId, ?int $vendorId, string $start, string $end): array
    {
        $query = DB::table('payments');
        $this->inRange($query, 'created_at', $start, $end, $tenantId);
        $this->scopeTenant($query, 'tenant_id', $tenantId);
        $this->scopeVendorPayments($query, $vendorId);

        return ['by_status' => (clone $query)->select('status', DB::raw('COUNT(*) as total'))->groupBy('status')->pluck('total', 'status')->mapWithKeys(static fn ($total, $code): array => [PaymentStatusCode::from((int) $code)->wireName() => (int) $total])->all(), 'by_provider' => (clone $query)->select('provider', DB::raw('COUNT(*) as total'))->groupBy('provider')->pluck('total', 'provider')->all()];
    }

    private function shipping(?int $tenantId, ?int $vendorId, string $start, string $end): array
    {
        $query = DB::table('shipments');
        $this->inRange($query, 'created_at', $start, $end, $tenantId);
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
            $this->inRange($query, 'created_at', $start, $end, $tenantId);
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
                $sub->selectRaw('1')->from('orders as vo')->whereColumn('vo.user_id', 'users.id')->where('vo.vendor_id', $vendorId)
                    ->whereNull('vo.replacement_for_return_id')->when($tenantId !== null, fn ($q) => $q->where('vo.tenant_id', $tenantId));
            });
        }

        return ['new_users' => $query->count()];
    }

    // ---------------------------------------------------------------------
    // Products
    // ---------------------------------------------------------------------

    private function products(?int $tenantId, ?int $vendorId, string $start, string $end): array
    {
        $query = DB::table('order_items as oi')->join('orders as o', 'o.id', '=', 'oi.order_id')
            ->whereNull('o.replacement_for_return_id');
        $this->inRangeRaw($query, 'COALESCE(o.placed_at, o.created_at)', $start, $end, $tenantId);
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
        // actually left the business is measured on settlement. This activity
        // report includes reversals of gift-card purchase funding.
        $population = DB::table('refunds as r');
        $this->inRange($population, 'r.created_at', $start, $end, $tenantId);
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
        $this->inRange($creditNotes, 'cn.issued_at', $start, $end, $tenantId);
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
    // Shared query fragments
    // ---------------------------------------------------------------------

    /**
     * Orders whose money was captured in the period (paid_at in range and a
     * captured payment_status), optionally restricted to a vendor via the
     * frozen orders.vendor_id snapshot.
     */
    private function capturedOrdersQuery(?int $tenantId, ?int $vendorId, string $start, string $end): Builder
    {
        $query = DB::table('orders as o')->whereNull('o.replacement_for_return_id')->where('o.is_gift_card_purchase', 0)
            ->whereIn('o.payment_status', self::CAPTURED_PAYMENT_STATUSES);
        $this->inRange($query, 'o.paid_at', $start, $end, $tenantId);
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
        $this->inRangeRaw($query, 'COALESCE(r.settled_at, r.updated_at)', $start, $end, $tenantId);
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
    private function inRange(Builder $query, string $column, string $start, string $end, ?int $tenantId): void
    {
        [$from, $to] = $this->bounds($start, $end, $tenantId);
        $query->where($column, '>=', $from)->where($column, '<', $to);
    }

    private function inRangeRaw(Builder $query, string $expression, string $start, string $end, ?int $tenantId): void
    {
        [$from, $to] = $this->bounds($start, $end, $tenantId);
        $query->whereRaw("{$expression} >= ?", [$from])->whereRaw("{$expression} < ?", [$to]);
    }

    /** @return array{0: string, 1: string} */
    private function bounds(string $start, string $end, ?int $tenantId): array
    {
        $settings = \Modules\Settings\App\Contracts\TenantSettingServiceInterface::class;
        $timezone = $tenantId === null || ! app()->bound($settings) ? null : app($settings)->findByTenantId($tenantId)?->timezone;
        $timezone = in_array($timezone, timezone_identifiers_list(), true) ? $timezone : config('app.timezone', 'UTC');

        return [
            CarbonImmutable::parse($start, $timezone)->startOfDay()->utc()->format('Y-m-d H:i:s'),
            CarbonImmutable::parse($end, $timezone)->addDay()->startOfDay()->utc()->format('Y-m-d H:i:s'),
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
