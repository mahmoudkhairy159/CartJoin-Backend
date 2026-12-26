<?php

declare(strict_types=1);

namespace Modules\Reports\App\Repositories;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Reports\App\Contracts\ProfitReportRepositoryInterface;
use Modules\SettlementPayout\App\Enums\PayoutReconciliationStatus;
use Modules\SettlementPayout\App\Enums\PayoutStatus;
use Modules\SettlementPayout\App\Enums\SettlementLineType;
use Modules\SettlementPayout\App\Enums\SettlementStatus;

final class ProfitReportRepository implements ProfitReportRepositoryInterface
{
    public function eachSaleBatch(?int $tenantId, ?int $vendorId, string $from, string $to, callable $consume): void
    {
        $query = DB::table('orders as o')->whereNull('o.replacement_for_return_id')
            ->where('o.is_gift_card_purchase', 0)
            ->whereIn('o.payment_status', [PaymentStatusCode::PAID->value, PaymentStatusCode::PARTIAL_REFUND->value, PaymentStatusCode::REFUNDED->value])
            ->where('o.paid_at', '>=', $from)->where('o.paid_at', '<', $to);
        $this->scope($query, 'o', $tenantId, $vendorId);
        $query->select('o.id', 'o.id as order_id', 'o.tenant_id', 'o.currency_id', 'o.paid_at', 'o.grand_total', 'o.discount_total', 'o.tax_total', 'o.shipping_total')
            ->chunkById(200, $consume, 'o.id', 'id');
    }

    public function eachRefundBatch(?int $tenantId, ?int $vendorId, string $from, string $to, callable $consume): void
    {
        $succeeded = RefundStatus::SUCCEEDED->value;
        $date = "COALESCE(r.settled_at, (SELECT MIN(h.created_at) FROM refund_status_history h WHERE h.refund_id = r.id AND h.tenant_id = r.tenant_id AND h.to_status = {$succeeded}))";
        $query = DB::table('refunds as r')->join('orders as o', function (JoinClause $join): void {
            $join->on('o.id', '=', 'r.order_id')->on('o.tenant_id', '=', 'r.tenant_id')->on('o.currency_id', '=', 'r.currency_id');
        })->where('o.is_gift_card_purchase', 0)->where('r.status', $succeeded)
            ->whereRaw($date.' >= ?', [$from])->whereRaw($date.' < ?', [$to]);
        $this->scope($query, 'o', $tenantId, $vendorId);
        $query->select('r.id', 'r.order_id', 'r.tenant_id', 'r.currency_id', 'r.amount', 'o.paid_at')
            ->chunkById(200, $consume, 'r.id', 'id');
    }

    public function closedStatementMovement(?int $tenantId, ?int $vendorId, string $from, string $to): array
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

    public function vendorPaid(?int $tenantId, ?int $vendorId, string $from, string $to): array
    {
        $query = DB::table('payouts as p')->where('p.status', PayoutStatus::PAID->value)
            ->where('p.transferred_at', '>=', $from)->where('p.transferred_at', '<', $to);
        $this->scope($query, 'p', $tenantId, $vendorId);

        return $query->select('p.currency_id')->selectRaw('SUM(p.amount) AS amount')
            ->selectRaw('SUM(CASE WHEN EXISTS (SELECT 1 FROM payout_reconciliation_entries b WHERE b.tenant_id = p.tenant_id AND b.candidate_payout_id = p.id AND b.status = ?) THEN p.amount ELSE 0 END) AS matched_amount',
                [PayoutReconciliationStatus::MATCHED->value])
            ->groupBy('p.currency_id')->get()->keyBy('currency_id')->all();
    }

    public function vendorReturned(?int $tenantId, ?int $vendorId, string $from, string $to): array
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
}
