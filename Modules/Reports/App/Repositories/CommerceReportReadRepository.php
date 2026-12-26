<?php

declare(strict_types=1);

namespace Modules\Reports\App\Repositories;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Refund\App\Enums\RefundDestination;
use Modules\Refund\App\Enums\RefundFundingRail;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Reports\App\Contracts\CommerceReportReadRepositoryInterface;

final class CommerceReportReadRepository implements CommerceReportReadRepositoryInterface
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

    public function currencyCodes(array $currencyIds): Collection
    {
        return DB::table('currencies')->whereIn('id', $currencyIds)->pluck('code', 'id');
    }

    public function capturedByCurrency(?int $tenantId, ?int $vendorId, string $start, string $end): Collection
    {
        if ($vendorId === null) {
            return $this->capturedPayments($tenantId, $start, $end)
                ->groupBy('p.currency_id')
                ->selectRaw('p.currency_id, SUM(p.amount) AS paid_total, COUNT(p.id) AS payment_count')
                ->get();
        }

        // Order totals before checkout v4 already include loyalty discounts.
        $external = 'o.grand_total - COALESCE(o.wallet_total, 0) - COALESCE(o.gift_card_total, 0)'
            .' - CASE WHEN o.pricing_snapshot_version >= 4 THEN COALESCE(o.loyalty_discount_total, 0) ELSE 0 END';

        return $this->capturedOrdersQuery($tenantId, $vendorId, $start, $end)
            ->groupBy('o.currency_id')
            ->selectRaw('o.currency_id, SUM(o.grand_total) AS paid_total, COUNT(o.id) AS order_count')
            ->selectRaw("SUM(CASE WHEN ({$external}) > 0 THEN {$external} ELSE 0 END) AS external_total")
            ->get();
    }

    public function capturedByProvider(?int $tenantId, ?int $vendorId, string $start, string $end): Collection
    {
        $payments = $this->capturedPayments($tenantId, $start, $end);
        if ($vendorId === null) {
            return $payments->groupBy('p.currency_id', 'p.provider')
                ->selectRaw('p.currency_id, p.provider, SUM(p.amount) AS amount')->get();
        }

        // A shared invoice proves participation, never the seller's share.
        // Attribute only a frozen allocation or an unambiguous direct charge.
        $orders = $this->capturedOrdersQuery($tenantId, $vendorId, $start, $end)
            ->select('o.id', 'o.tenant_id', 'o.currency_id', 'o.invoice_id');
        $allocated = (clone $payments)->where('p.metadata->has_order_allocations', true)
            ->join('payment_intents as pi', 'pi.id', '=', 'p.payment_intent_id')
            ->whereColumn('pi.tenant_id', 'p.tenant_id')->whereColumn('pi.currency_id', 'p.currency_id')
            ->whereColumn('pi.invoice_id', 'p.invoice_id')->whereColumn('pi.provider', 'p.provider')
            ->whereColumn('pi.amount', 'p.amount')
            ->join('payment_intent_order_allocations as a', 'a.payment_intent_id', '=', 'pi.id')
            ->joinSub($orders, 'seller', 'seller.id', '=', 'a.order_id')
            ->whereColumn('a.tenant_id', 'p.tenant_id')->whereColumn('a.currency_id', 'p.currency_id')
            ->whereColumn('seller.tenant_id', 'p.tenant_id')->whereColumn('seller.currency_id', 'p.currency_id')
            ->whereColumn('seller.invoice_id', 'p.invoice_id')->where('a.external_amount', '>', 0)
            ->whereColumn('a.external_amount', '<=', 'p.amount')
            ->select('p.id', 'p.currency_id', 'p.provider', 'a.external_amount as amount');
        $direct = $payments->joinSub($orders, 'seller', 'seller.id', '=', 'p.order_id')
            ->whereColumn('seller.tenant_id', 'p.tenant_id')->whereColumn('seller.currency_id', 'p.currency_id')
            ->whereNull('p.invoice_id')
            ->select('p.id', 'p.currency_id', 'p.provider', 'p.amount');

        return DB::query()->fromSub($allocated->unionAll($direct), 'attributed')
            ->groupBy('currency_id', 'provider')
            ->selectRaw('currency_id, provider, SUM(amount) AS amount, COUNT(DISTINCT id) AS payment_count')->get();
    }

    public function settledByCurrency(?int $tenantId, ?int $vendorId, string $start, string $end): Collection
    {
        $externalRailSql = '('.self::EXTERNAL_RAIL_SQL.')';
        $walletRailSql = '('.self::WALLET_RAIL_SQL.')';
        $giftCardRailSql = '('.self::GIFT_CARD_RAIL_SQL.')';
        $refunds = $this->succeededRefundsQuery($tenantId, $vendorId, $start, $end)
            ->whereNotExists(fn (Builder $purchase) => $purchase->selectRaw('1')->from('orders as gp')
                ->whereColumn('gp.tenant_id', 'r.tenant_id')->whereColumn('gp.id', 'r.order_id')->where('gp.is_gift_card_purchase', 1));

        return $refunds->groupBy('r.currency_id')->selectRaw(
            'r.currency_id, COALESCE(SUM(r.amount), 0) AS refunded_total, '
            ."COALESCE(SUM(CASE WHEN {$externalRailSql} THEN r.amount ELSE 0 END), 0) AS refunded_external, "
            ."COALESCE(SUM(CASE WHEN {$walletRailSql} THEN r.amount ELSE 0 END), 0) AS refunded_wallet, "
            ."COALESCE(SUM(CASE WHEN {$giftCardRailSql} THEN r.amount ELSE 0 END), 0) AS refunded_gift_card"
        )->get();
    }

    public function orders(?int $tenantId, ?int $vendorId, string $start, string $end): array
    {
        $query = DB::table('orders as o')->whereNull('o.replacement_for_return_id');
        $this->inRangeRaw($query, 'COALESCE(o.placed_at, o.created_at)', $start, $end);
        $this->scopeTenant($query, 'o.tenant_id', $tenantId);
        $query->when($vendorId !== null, fn (Builder $orders) => $orders->where('o.vendor_id', $vendorId));

        $byStatus = $query->select('o.status', DB::raw('COUNT(o.id) AS total'))->groupBy('o.status')->pluck('total', 'o.status')->mapWithKeys(static fn ($total, $code): array => [OrderStatusCode::from((int) $code)->wireName() => (int) $total])->all();

        return ['order_count' => array_sum($byStatus), 'by_status' => $byStatus];
    }

    public function inventory(?int $tenantId, ?int $vendorId): array
    {
        $query = DB::table('inventory_balances as b');
        $this->scopeTenant($query, 'b.tenant_id', $tenantId);
        if ($vendorId !== null) {
            $query->join('product_variants as v', 'v.id', '=', 'b.variant_id')->join('products as p', 'p.id', '=', 'v.product_id')
                ->whereColumn('v.tenant_id', 'b.tenant_id')->whereColumn('p.tenant_id', 'b.tenant_id')->where('p.vendor_id', $vendorId);
        }

        $totals = $query->selectRaw('SUM(b.on_hand) AS on_hand, SUM(b.reserved) AS reserved')
            ->selectRaw('SUM(CASE WHEN b.on_hand - b.reserved <= b.low_stock_threshold THEN 1 ELSE 0 END) AS low_stock')
            ->selectRaw('SUM(CASE WHEN b.on_hand - b.reserved <= 0 THEN 1 ELSE 0 END) AS out_of_stock')->first();

        return [
            'on_hand' => (int) $totals->on_hand,
            'reserved' => (int) $totals->reserved,
            'low_stock' => (int) $totals->low_stock,
            'out_of_stock' => (int) $totals->out_of_stock,
        ];
    }

    public function payments(?int $tenantId, ?int $vendorId, string $start, string $end): array
    {
        $query = DB::table('payments');
        $this->inRange($query, 'created_at', $start, $end);
        $this->scopeTenant($query, 'tenant_id', $tenantId);
        $this->scopeVendorPayments($query, $vendorId);

        $statuses = (clone $query)->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');
        $providers = $query->selectRaw('provider, COUNT(*) AS total')->groupBy('provider')->pluck('total', 'provider');

        return [
            'by_status' => $statuses->mapWithKeys(static fn ($total, $code): array => [PaymentStatusCode::from((int) $code)->wireName() => (int) $total])->all(),
            'by_provider' => $providers->all(),
        ];
    }

    public function shipping(?int $tenantId, ?int $vendorId, string $start, string $end): array
    {
        $query = DB::table('shipments');
        $this->inRange($query, 'created_at', $start, $end);
        $this->scopeTenant($query, 'tenant_id', $tenantId);
        if ($vendorId !== null) {
            $query->where('vendor_id', $vendorId);
        }
        $byStatus = $query->select('status', DB::raw('COUNT(*) as total'))->groupBy('status')->pluck('total', 'status')->map(static fn ($total): int => (int) $total)->all();

        return ['shipment_count' => array_sum($byStatus), 'by_status' => $byStatus];
    }

    public function users(?int $tenantId, ?int $vendorId, string $start, string $end): array
    {
        $query = DB::table('users')->where('is_guest', 0);
        if ($tenantId !== null) {
            $query->whereExists(fn ($q) => $q->selectRaw('1')->from('tenant_customers as tc')
                ->whereColumn('tc.user_id', 'users.id')->where('tc.tenant_id', $tenantId)
                ->where('tc.created_at', '>=', $start)->where('tc.created_at', '<', $end));
        } else {
            $this->inRange($query, 'created_at', $start, $end);
        }
        if ($vendorId !== null) {
            // Seller customer counts require at least one owned order in this store.
            $query->whereExists(function (Builder $sub) use ($vendorId, $tenantId): void {
                $sub->selectRaw('1')->from('orders as vo')->whereColumn('vo.user_id', 'users.id')->where('vo.vendor_id', $vendorId)
                    ->whereNull('vo.replacement_for_return_id')->when($tenantId !== null, fn ($q) => $q->where('vo.tenant_id', $tenantId));
            });
        }

        return ['new_users' => $query->count()];
    }

    public function products(?int $tenantId, ?int $vendorId, string $start, string $end): Collection
    {
        $query = DB::table('order_items as oi')->join('orders as o', 'o.id', '=', 'oi.order_id')
            ->whereColumn('oi.tenant_id', 'o.tenant_id')
            ->whereNull('o.replacement_for_return_id');
        $this->inRangeRaw($query, 'COALESCE(o.placed_at, o.created_at)', $start, $end);
        $this->scopeTenant($query, 'oi.tenant_id', $tenantId);
        if ($vendorId !== null) {
            // AUTH-001: ownership is the frozen order_items.vendor_id snapshot,
            // never the mutable/deletable products row.
            $query->where('oi.vendor_id', $vendorId);
        }

        return $query
            ->select('oi.product_id', 'oi.product_name', DB::raw('SUM(oi.quantity) AS quantity'), DB::raw('SUM(oi.line_total - oi.refunded_amount) AS revenue'), DB::raw('SUM(oi.refunded_amount) AS refunded'))
            ->groupBy('oi.product_id', 'oi.product_name')
            ->orderByDesc('revenue')
            ->limit(10)
            ->get();
    }

    public function refunds(?int $tenantId, ?int $vendorId, string $start, string $end): array
    {
        // Population: refunds raised in the period (created_at). Money that
        // actually left the business is measured on settlement. This activity
        // report includes reversals of gift-card purchase funding.
        $population = DB::table('refunds as r');
        $this->inRange($population, 'r.created_at', $start, $end);
        $this->scopeTenant($population, 'r.tenant_id', $tenantId);
        $this->scopeVendorRefunds($population, $vendorId);

        $byStatusRows = (clone $population)->select('r.status', DB::raw('COUNT(r.id) AS total'), DB::raw('COALESCE(SUM(r.amount), 0) AS amount'))->groupBy('r.status')->get();
        $destinations = $population->selectRaw('r.destination, COUNT(r.id) AS total')->groupBy('r.destination')->get();
        $total = $this->succeededRefundsQuery($tenantId, $vendorId, $start, $end)->sum('r.amount');

        $creditNotes = DB::table('credit_notes as cn');
        $this->inRange($creditNotes, 'cn.issued_at', $start, $end);
        $this->scopeTenant($creditNotes, 'cn.tenant_id', $tenantId);
        if ($vendorId !== null) {
            $creditNotes->whereExists(function (Builder $sub) use ($vendorId): void {
                $sub->selectRaw('1')
                    ->from('refunds as cr')
                    ->join('order_items as coi', 'coi.order_id', '=', 'cr.order_id')
                    ->whereColumn('cr.id', 'cn.refund_id')
                    ->whereColumn('cr.tenant_id', 'cn.tenant_id')->whereColumn('coi.tenant_id', 'cn.tenant_id')
                    ->where('coi.vendor_id', $vendorId);
            });
        }
        $creditNoteRow = $creditNotes->selectRaw('COUNT(cn.id) AS credit_note_count, COALESCE(SUM(cn.grand_total), 0) AS credit_note_total')->first();

        return [$byStatusRows, $destinations, $total, $creditNoteRow];
    }

    private function capturedPayments(?int $tenantId, string $start, string $end): Builder
    {
        $captured = DB::table('payments as p')->whereIn('p.status', self::CAPTURED_PAYMENT_STATUSES)
            ->whereNotExists(fn (Builder $purchase) => $purchase->selectRaw('1')->from('orders as gp')
                ->whereColumn('gp.tenant_id', 'p.tenant_id')->where('gp.is_gift_card_purchase', 1)
                ->where(fn (Builder $link) => $link->whereColumn('gp.id', 'p.order_id')
                    ->orWhereColumn('gp.invoice_id', 'p.invoice_id')));
        $this->inRange($captured, 'p.paid_at', $start, $end);
        $this->scopeTenant($captured, 'p.tenant_id', $tenantId);

        return $captured;
    }

    /**
     * Orders whose money was captured in the period (paid_at in range and a
     * captured payment_status), optionally restricted to a vendor via the
     * frozen orders.vendor_id snapshot.
     */
    private function capturedOrdersQuery(?int $tenantId, int $vendorId, string $start, string $end): Builder
    {
        $query = DB::table('orders as o')->whereNull('o.replacement_for_return_id')->where('o.is_gift_card_purchase', 0)
            ->whereIn('o.payment_status', self::CAPTURED_PAYMENT_STATUSES);
        $this->inRange($query, 'o.paid_at', $start, $end);
        $this->scopeTenant($query, 'o.tenant_id', $tenantId);
        $query->where('o.vendor_id', $vendorId);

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
        $this->scopeVendorRefunds($query, $vendorId);

        return $query;
    }

    private function scopeTenant(Builder $query, string $column, ?int $tenantId): void
    {
        if ($tenantId !== null) {
            $query->where($column, $tenantId);
        }
    }

    private function scopeVendorRefunds(Builder $query, ?int $vendorId): void
    {
        if ($vendorId !== null) {
            $query->whereExists(fn (Builder $orders) => $orders->selectRaw('1')->from('orders as vo')
                ->whereColumn('vo.id', 'r.order_id')->whereColumn('vo.tenant_id', 'r.tenant_id')
                ->whereColumn('vo.currency_id', 'r.currency_id')->where('vo.vendor_id', $vendorId));
        }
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
                $sub->selectRaw('1')->from('orders as vo')->whereColumn('vo.id', 'payments.order_id')
                    ->whereColumn('vo.tenant_id', 'payments.tenant_id')->where('vo.vendor_id', $vendorId);
            })->orWhereExists(function (Builder $sub) use ($vendorId): void {
                $sub->selectRaw('1')->from('invoice_items as vii')->join('invoices as vi', 'vi.id', '=', 'vii.invoice_id')
                    ->whereColumn('vi.id', 'payments.invoice_id')->whereColumn('vi.tenant_id', 'payments.tenant_id')
                    ->where('vii.vendor_id', $vendorId);
            });
        });
    }

    /**
     * Sargable half-open timestamp range: [start 00:00:00, end + 1 day 00:00:00).
     * Works identically on MySQL and SQLite (no DATE() wrapping).
     */
    private function inRange(Builder $query, string $column, string $start, string $end): void
    {
        $query->where($column, '>=', $start)->where($column, '<', $end);
    }

    private function inRangeRaw(Builder $query, string $expression, string $start, string $end): void
    {
        $query->whereRaw("{$expression} >= ?", [$start])->whereRaw("{$expression} < ?", [$end]);
    }
}
