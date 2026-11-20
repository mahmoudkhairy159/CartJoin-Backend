<?php

declare(strict_types=1);

namespace Modules\Reports\App\Services\Generators;

use App\Contracts\Tenancy\TenantContextInterface;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Commission\App\Contracts\CommissionFinanceReportInterface;
use Modules\Commission\App\Support\CommissionMath;
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Payment\App\Contracts\MerchantFundingReadInterface;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\SettlementPayout\App\Enums\PayoutStatus;
use Modules\SettlementPayout\App\Enums\PayoutReconciliationStatus;
use Modules\SettlementPayout\App\Enums\SettlementLineType;
use Modules\SettlementPayout\App\Enums\SettlementStatus;

final readonly class ProfitReport
{
    public const DEFINITION_VERSION = 5;

    public function __construct(
        private CommissionFinanceReportInterface $fees,
        private TenantContextInterface $context,
        private MerchantFundingReadInterface $funding,
    ) {}

    public function generate(?int $tenantId, ?int $vendorId, string $start, string $end): array
    {
        $resolvedTenant = $this->context->id();
        abort_unless($resolvedTenant === null || $resolvedTenant === $tenantId, 404);

        $from = CarbonImmutable::parse($start, 'UTC')->startOfDay()->toDateTimeString();
        $to = CarbonImmutable::parse($end, 'UTC')->addDay()->startOfDay()->toDateTimeString();
        $asOf = CarbonImmutable::now('UTC');
        $rollout = $this->funding->rolloutAt();
        $fees = $this->fees->forPeriod($tenantId, $vendorId, $from, $to);
        $sales = $this->sales($tenantId, $vendorId, $from, $to, $asOf, $rollout);
        $refunds = $this->refunds($tenantId, $vendorId, $from, $to, $asOf, $rollout);
        $settled = $this->closedStatementMovement($tenantId, $vendorId, $from, $to);
        $paid = $this->vendorPaid($tenantId, $vendorId, $from, $to);
        $returned = $this->vendorReturned($tenantId, $vendorId, $from, $to);

        $currencyIds = array_unique([...array_keys($fees), ...array_keys($sales), ...array_keys($refunds), ...array_keys($settled), ...array_keys($paid), ...array_keys($returned)]);
        sort($currencyIds, SORT_NUMERIC);
        $codes = DB::table('currencies')->whereIn('id', $currencyIds)->pluck('code', 'id');
        $rows = [];
        foreach ($currencyIds as $id) {
            $fee = $fees[$id] ?? [];
            $sale = $sales[$id] ?? [];
            $refundRows = $refunds[$id] ?? [];
            $gross = $sale['gross_sales'] ?? '0.00';
            $refund = $refundRows['refunds'] ?? '0.00';
            $unknownOrders = $sale['unproven_captured_order_count'] ?? 0;
            $unknownRefunds = $refundRows['unproven_refund_count'] ?? 0;
            $rows[] = [
                'currency_id' => (int) $id,
                'currency_code' => $codes->get($id),
                'gross_sales' => $gross,
                'refunds' => $refund,
                'net_sales' => $unknownOrders === 0 && $unknownRefunds === 0 ? bcsub($gross, $refund, 2) : null,
                'discounts' => $sale['discounts'] ?? '0.00',
                'tax_collected' => $sale['tax_collected'] ?? '0.00',
                'shipping_collected' => $sale['shipping_collected'] ?? '0.00',
                'order_count' => $sale['order_count'] ?? 0,
                'refund_count' => $refundRows['refund_count'] ?? 0,
                'recorded_legacy_order_count' => $sale['recorded_legacy_order_count'] ?? 0,
                'unproven_captured_order_count' => $unknownOrders,
                'unproven_refund_count' => $unknownRefunds,
                'commission_earned' => $fee['commission_earned'] ?? '0.00',
                'commission_adjustments' => $fee['commission_adjustments'] ?? '0.00',
                'net_commission' => $fee === [] ? '0.00' : $fee['net_commission'],
                'manual_vendor_adjustments' => $fee['manual_vendor_adjustments'] ?? '0.00',
                'manual_vendor_adjustment_count' => $fee['manual_vendor_adjustment_count'] ?? 0,
                'unknown_automatic_adjustment_count' => $fee['unknown_automatic_adjustment_count'] ?? 0,
                'pending_refund_effect_count' => $fee['pending_refund_effect_count'] ?? 0,
                'fee_summary_complete' => $fee['complete'] ?? true,
                'closed_statement_movement' => $this->money($settled[$id]->amount ?? null),
                'vendor_paid' => $this->money($paid[$id]->amount ?? null),
                'vendor_paid_bank_matched' => $this->money($paid[$id]->matched_amount ?? null),
                'vendor_payout_returns' => $this->money($returned[$id]->amount ?? null),
                'vendor_net_paid' => bcsub($this->money($paid[$id]->amount ?? null), $this->money($returned[$id]->amount ?? null), 2),
            ];
        }

        return ['currency_rows' => $rows];
    }

    private function sales(?int $tenantId, ?int $vendorId, string $from, string $to, CarbonImmutable $asOf, ?string $rollout): array
    {
        $query = DB::table('orders as o')->whereNull('o.replacement_for_return_id')
            ->where('o.is_gift_card_purchase', 0)
            ->whereIn('o.payment_status', [PaymentStatusCode::PAID->value, PaymentStatusCode::PARTIAL_REFUND->value, PaymentStatusCode::REFUNDED->value])
            ->where('o.paid_at', '>=', $from)->where('o.paid_at', '<', $to);
        $this->scope($query, 'o', $tenantId, $vendorId);

        $sales = [];
        $query->select('o.id', 'o.id as order_id', 'o.tenant_id', 'o.currency_id', 'o.paid_at', 'o.grand_total', 'o.discount_total', 'o.tax_total', 'o.shipping_total')
            ->chunkById(200, function (Collection $rows) use (&$sales, $asOf, $rollout): void {
                $proofs = $this->fundingProofs($rows, $asOf);
                foreach ($rows as $row) {
                    $state = $this->fundingState($row, $proofs, $rollout);
                    if ($state === 'test') {
                        continue;
                    }
                    $sale =& $sales[(int) $row->currency_id];
                    if ($state === 'unknown') {
                        $sale['unproven_captured_order_count'] = ($sale['unproven_captured_order_count'] ?? 0) + 1;

                        continue;
                    }
                    foreach (['gross_sales' => 'grand_total', 'discounts' => 'discount_total', 'tax_collected' => 'tax_total', 'shipping_collected' => 'shipping_total'] as $metric => $column) {
                        $sale[$metric] = bcadd($sale[$metric] ?? '0.00', $this->money($row->{$column}), 2);
                    }
                    $sale['order_count'] = ($sale['order_count'] ?? 0) + 1;
                    if ($state === 'legacy') {
                        $sale['recorded_legacy_order_count'] = ($sale['recorded_legacy_order_count'] ?? 0) + 1;
                    }
                }
            }, 'o.id', 'id');

        return $sales;
    }

    private function refunds(?int $tenantId, ?int $vendorId, string $from, string $to, CarbonImmutable $asOf, ?string $rollout): array
    {
        $succeeded = RefundStatus::SUCCEEDED->value;
        $date = "COALESCE(r.settled_at, (SELECT MIN(h.created_at) FROM refund_status_history h WHERE h.refund_id = r.id AND h.tenant_id = r.tenant_id AND h.to_status = {$succeeded}))";
        $query = DB::table('refunds as r')->join('orders as o', function (JoinClause $join): void {
            $join->on('o.id', '=', 'r.order_id')->on('o.tenant_id', '=', 'r.tenant_id')->on('o.currency_id', '=', 'r.currency_id');
        })->where('o.is_gift_card_purchase', 0)->where('r.status', $succeeded)
            ->whereRaw($date.' >= ?', [$from])->whereRaw($date.' < ?', [$to]);
        $this->scope($query, 'o', $tenantId, $vendorId);

        $refunds = [];
        $query->select('r.id', 'r.order_id', 'r.tenant_id', 'r.currency_id', 'r.amount', 'o.paid_at')
            ->chunkById(200, function (Collection $rows) use (&$refunds, $asOf, $rollout): void {
                $proofs = $this->fundingProofs($rows, $asOf);
                foreach ($rows as $row) {
                    $state = $this->fundingState($row, $proofs, $rollout);
                    if ($state === 'test') {
                        continue;
                    }
                    $refund =& $refunds[(int) $row->currency_id];
                    if ($state === 'unknown') {
                        $refund['unproven_refund_count'] = ($refund['unproven_refund_count'] ?? 0) + 1;

                        continue;
                    }
                    $refund['refunds'] = bcadd($refund['refunds'] ?? '0.00', $this->money($row->amount), 2);
                    $refund['refund_count'] = ($refund['refund_count'] ?? 0) + 1;
                }
            }, 'r.id', 'id');

        return $refunds;
    }

    private function fundingProofs(Collection $rows, CarbonImmutable $asOf): array
    {
        $proofs = [];
        foreach ($rows->groupBy('tenant_id') as $tenantId => $children) {
            $ids = $children->pluck('order_id')->map(fn ($id): int => (int) $id)->unique()->values()->all();
            $proofs[$tenantId] = $this->funding->forOrders((int) $tenantId, $ids, $asOf);
        }

        return $proofs;
    }

    private function fundingState(object $row, array $proofs, ?string $rollout): string
    {
        $state = $proofs[$row->tenant_id][$row->order_id]['state'] ?? null;
        if ($state === 'observed' || $state === 'test') {
            return $state;
        }

        return $rollout !== null && $row->paid_at !== null && CarbonImmutable::parse($row->paid_at, 'UTC')->lt(CarbonImmutable::parse($rollout, 'UTC'))
            ? 'legacy'
            : 'unknown';
    }

    private function closedStatementMovement(?int $tenantId, ?int $vendorId, string $from, string $to): array
    {
        // Count a signed effect at statement close once, even when its balance is
        // carried into a subsequent statement before an actual transfer.
        $query = DB::table('settlement_lines as line')->join('settlements as s', function (JoinClause $join): void {
            $join->on('s.id', '=', 'line.settlement_id')->on('s.tenant_id', '=', 'line.tenant_id')
                ->on('s.vendor_id', '=', 'line.vendor_id')->on('s.currency_id', '=', 'line.currency_id');
        })->whereNotIn('s.status', [SettlementStatus::GENERATING->value, SettlementStatus::FAILED->value])
            ->whereNotIn('line.line_type', [SettlementLineType::CARRY_FORWARD->value, SettlementLineType::PAYOUT_RETURN->value])
            ->where('s.closed_at', '>=', $from)->where('s.closed_at', '<', $to);
        $this->scope($query, 's', $tenantId, $vendorId);

        return $query->select('s.currency_id')->selectRaw('SUM(line.amount) AS amount')
            ->groupBy('s.currency_id')->get()->keyBy('currency_id')->all();
    }

    private function vendorPaid(?int $tenantId, ?int $vendorId, string $from, string $to): array
    {
        $query = DB::table('payouts as p')->where('p.status', PayoutStatus::PAID->value)
            ->where('p.transferred_at', '>=', $from)->where('p.transferred_at', '<', $to);
        $this->scope($query, 'p', $tenantId, $vendorId);

        return $query->select('p.currency_id')->selectRaw('SUM(p.amount) AS amount')
            ->selectRaw('SUM(CASE WHEN EXISTS (SELECT 1 FROM payout_reconciliation_entries b WHERE b.tenant_id = p.tenant_id AND b.candidate_payout_id = p.id AND b.status = ?) THEN p.amount ELSE 0 END) AS matched_amount',
                [PayoutReconciliationStatus::MATCHED->value])
            ->groupBy('p.currency_id')->get()->keyBy('currency_id')->all();
    }

    private function vendorReturned(?int $tenantId, ?int $vendorId, string $from, string $to): array
    {
        $query = DB::table('payout_return_postings as r')->where('r.recorded_at', '>=', $from)->where('r.recorded_at', '<', $to);
        $this->scope($query, 'r', $tenantId, $vendorId);

        return $query->select('r.currency_id')->selectRaw('SUM(r.amount) AS amount')
            ->groupBy('r.currency_id')->get()->keyBy('currency_id')->all();
    }

    private function scope(Builder $query, string $alias, ?int $tenantId, ?int $vendorId): void
    {
        if ($tenantId !== null) {
            $query->where($alias.'.tenant_id', $tenantId);
        }
        if ($vendorId !== null) {
            $query->where($alias.'.vendor_id', $vendorId);
        }
    }

    private function money(mixed $amount): string
    {
        return CommissionMath::roundHalfUp($amount ?? '0.00', 2);
    }
}
