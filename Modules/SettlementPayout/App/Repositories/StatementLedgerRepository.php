<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Repositories;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\SettlementPayout\App\Contracts\StatementLedgerRepositoryInterface;
use Modules\SettlementPayout\App\Enums\PayoutReconciliationStatus;
use Modules\SettlementPayout\App\Enums\PayoutStatus;
use Modules\SettlementPayout\App\Enums\SettlementLineType;
use Modules\SettlementPayout\App\Enums\SettlementStatus;
use Modules\SettlementPayout\App\Models\Settlement;
use Modules\SettlementPayout\App\Support\SourceEventKeyBuilder;

final class StatementLedgerRepository extends CustomBaseRepository implements StatementLedgerRepositoryInterface
{
    public function model(): string
    {
        return Settlement::class;
    }

    public function currencyCode(int $currencyId): ?string
    {
        return DB::table('currencies')->where('id', $currencyId)->value('code');
    }

    public function hasIncompleteSettlementEffects(int $tenantId, int $vendorId, int $currencyId, string $to): bool
    {
        $closed = $this->statements($tenantId, $vendorId, $currencyId);

        return (clone $closed)->whereNull('s.closed_at')->where('s.net_amount', '<>', 0)->exists()
            || $closed->where(function (Builder $query) use ($to): void {
                $query->whereNull('s.closed_at')->orWhere('s.closed_at', '<', $to);
            })->whereExists(function (Builder $query): void {
                $query->selectRaw('1')->from('settlement_lines as l')->whereColumn('l.settlement_id', 's.id')->where('l.amount', '<>', 0)
                    ->where(function (Builder $unproven): void {
                        $unproven->whereNull('s.closed_at')->orWhereColumn('l.tenant_id', '<>', 's.tenant_id')
                            ->orWhereNull('l.vendor_id')->orWhereColumn('l.vendor_id', '<>', 's.vendor_id')
                            ->orWhereNull('l.currency_id')->orWhereColumn('l.currency_id', '<>', 's.currency_id');
                    });
            })->exists() || $this->statements($tenantId, $vendorId, $currencyId)
                ->whereExists(function (Builder $query) use ($to): void {
                    $query->selectRaw('1')->from('payouts as p')->whereColumn('p.settlement_id', 's.id')
                        ->where('p.status', PayoutStatus::PAID->value)
                        ->where(function (Builder $unproven) use ($to): void {
                            $unproven->whereNull('p.transferred_at')->orWhere(function (Builder $inScope) use ($to): void {
                                $inScope->where('p.transferred_at', '<', $to)->where(function (Builder $mismatched): void {
                                    $mismatched->whereNull('s.closed_at')->orWhereColumn('p.tenant_id', '<>', 's.tenant_id')
                                        ->orWhereNull('p.vendor_id')->orWhereColumn('p.vendor_id', '<>', 's.vendor_id')
                                        ->orWhereNull('p.currency_id')->orWhereColumn('p.currency_id', '<>', 's.currency_id');
                                });
                            });
                        });
                })->exists();
    }

    public function settlementEffects(int $tenantId, int $vendorId, int $currencyId, string $from, string $to): iterable
    {
        $closed = $this->statements($tenantId, $vendorId, $currencyId)->where('s.closed_at', '>=', $from)->where('s.closed_at', '<', $to);
        $statements = (clone $closed)->selectRaw(<<<'SQL'
            'statement' as kind, s.id as source_id, s.closed_at as posted_at, s.closed_at as effective_at,
            s.id as settlement_id, s.settlement_number, null as line_id, null as line_type, null as source_settlement_id,
            null as order_id, null as order_item_id, null as refund_id, null as refund_item_id, null as commission_id,
            null as adjustment_id, null as payout_id, null as payout_number, null as metadata,
            0 as amount, s.net_amount as source_amount, s.period_start, s.period_end, 0 as sort_kind,
            null as bank_entry_id
            SQL);

        $carry = SettlementLineType::CARRY_FORWARD->value;
        $lines = (clone $closed)->join('settlement_lines as l', function (JoinClause $join): void {
            $join->on('l.settlement_id', '=', 's.id')->on('l.tenant_id', '=', 's.tenant_id')
                ->on('l.vendor_id', '=', 's.vendor_id')->on('l.currency_id', '=', 's.currency_id');
        })->leftJoin('order_item_commissions as c', function (JoinClause $join): void {
            $join->on('c.id', '=', 'l.source_id')->on('c.tenant_id', '=', 'l.tenant_id')
                ->on('c.vendor_id', '=', 'l.vendor_id')->on('c.currency_id', '=', 'l.currency_id')
                ->whereIn('l.source_type', ['sale', 'commission', 'coupon_funding', 'price_list_funding']);
        })->leftJoin('commission_adjustments as a', function (JoinClause $join): void {
            $join->on('a.id', '=', 'l.source_id')->on('a.tenant_id', '=', 'l.tenant_id')
                ->on('a.vendor_id', '=', 'l.vendor_id')->on('a.currency_id', '=', 'l.currency_id')
                ->whereIn('l.source_type', ['commission_reversal', 'manual_adjustment', 'adjustment']);
        })->leftJoin('refund_items as ri', function (JoinClause $join): void {
            $join->on('ri.id', '=', 'l.source_id')->whereIn('l.source_type', ['refund', 'coupon_funding_reversal', 'price_list_funding_reversal']);
        })->leftJoin('refunds as r', function (JoinClause $join): void {
            $join->on('r.id', '=', 'ri.refund_id')->on('r.tenant_id', '=', 'l.tenant_id')->on('r.currency_id', '=', 'l.currency_id');
        })->leftJoin('order_items as i', function (JoinClause $join): void {
            $join->on('i.id', '=', 'ri.order_item_id')->on('i.tenant_id', '=', 'l.tenant_id')->on('i.vendor_id', '=', 'l.vendor_id')
                ->on('i.order_id', '=', 'r.order_id');
        })->leftJoin('settlement_payment_evidence as e', function (JoinClause $join): void {
            $join->on('e.id', '=', 'l.source_id')->on('e.tenant_id', '=', 'l.tenant_id')
                ->on('e.vendor_id', '=', 'l.vendor_id')->on('e.currency_id', '=', 'l.currency_id')
                ->whereIn('l.source_type', ['chargeback', 'chargeback_reversal', 'seller_cod_collected', 'seller_cod_refunded']);
        })->selectRaw(<<<'SQL'
            l.source_type as kind, l.source_id, s.closed_at as posted_at, l.effective_at,
            s.id as settlement_id, s.settlement_number, l.id as line_id, l.line_type, a.source_settlement_id,
            COALESCE(c.order_id, a.order_id, i.order_id, e.order_id) as order_id,
            COALESCE(c.order_item_id, a.order_item_id, i.id) as order_item_id,
            COALESCE(a.refund_id, CASE WHEN i.id IS NOT NULL THEN r.id END, e.refund_id) as refund_id,
            CASE WHEN i.id IS NOT NULL THEN ri.id END as refund_item_id,
            COALESCE(c.id, a.order_item_commission_id) as commission_id, a.id as adjustment_id,
            null as payout_id, null as payout_number, l.metadata,
            CASE WHEN l.line_type IN (?, ?) THEN 0 ELSE l.amount END as amount, l.amount as source_amount,
            s.period_start, s.period_end, 1 as sort_kind, null as bank_entry_id
            SQL, [$carry, SettlementLineType::PAYOUT_RETURN->value]);

        $payouts = $this->paid($tenantId, $vendorId, $currencyId)->where('p.transferred_at', '>=', $from)->where('p.transferred_at', '<', $to)
            ->selectRaw(<<<'SQL'
                'payout' as kind, p.id as source_id, p.transferred_at as posted_at, p.transferred_at as effective_at,
                s.id as settlement_id, s.settlement_number, null as line_id, null as line_type, null as source_settlement_id,
                null as order_id, null as order_item_id, null as refund_id, null as refund_item_id, null as commission_id,
                null as adjustment_id, p.id as payout_id, p.payout_number, null as metadata,
                -p.amount as amount, p.amount as source_amount, s.period_start, s.period_end, 2 as sort_kind,
                (SELECT MIN(b.id) FROM payout_reconciliation_entries b WHERE b.tenant_id = p.tenant_id AND b.candidate_payout_id = p.id AND b.status = ?) AS bank_entry_id
                SQL, [PayoutReconciliationStatus::MATCHED->value]);

        $returns = $this->paid($tenantId, $vendorId, $currencyId)->join('payout_return_postings as r', function (JoinClause $join): void {
            $join->on('r.tenant_id', '=', 'p.tenant_id')->on('r.payout_id', '=', 'p.id')
                ->on('r.vendor_id', '=', 'p.vendor_id')->on('r.currency_id', '=', 'p.currency_id');
        })->where('r.recorded_at', '>=', $from)->where('r.recorded_at', '<', $to)->selectRaw(<<<'SQL'
            'payout_return' as kind, r.id as source_id, r.recorded_at as posted_at, r.effective_at as effective_at,
            s.id as settlement_id, s.settlement_number, null as line_id, null as line_type, s.id as source_settlement_id,
            null as order_id, null as order_item_id, null as refund_id, null as refund_item_id, null as commission_id,
            null as adjustment_id, p.id as payout_id, p.payout_number, null as metadata,
            r.amount as amount, r.amount as source_amount, s.period_start, s.period_end, 3 as sort_kind, r.entry_id as bank_entry_id
            SQL);

        foreach ($statements->unionAll($lines)->unionAll($payouts)->unionAll($returns)->orderBy('posted_at')->orderBy('settlement_id')->orderBy('sort_kind')->orderBy('line_id')->orderBy('source_id')->lazy(1000) as $entry) {
            yield (array) $entry;
        }
    }

    private function statements(int $tenantId, int $vendorId, int $currencyId): Builder
    {
        return DB::table('settlements as s')->where('s.tenant_id', $tenantId)->where('s.vendor_id', $vendorId)->where('s.currency_id', $currencyId)
            ->whereNotIn('s.status', [SettlementStatus::GENERATING->value, SettlementStatus::FAILED->value]);
    }

    private function paid(int $tenantId, int $vendorId, int $currencyId): Builder
    {
        return $this->statements($tenantId, $vendorId, $currencyId)->join('payouts as p', function (JoinClause $join): void {
            $join->on('p.settlement_id', '=', 's.id')->on('p.tenant_id', '=', 's.tenant_id')
                ->on('p.vendor_id', '=', 's.vendor_id')->on('p.currency_id', '=', 's.currency_id');
        })->where('p.status', PayoutStatus::PAID->value);
    }

    public function commissionLinks(int $tenantId, int $vendorId, int $currencyId, array $sources, string $asOf): array
    {
        $keys = [];
        foreach ($sources as $index => $row) {
            $keys[SourceEventKeyBuilder::forFinancialSource($tenantId, $row['kind'], $row['source_id'])] = $index;
            if ($row['kind'] === 'commission_reversal') {
                $keys[SourceEventKeyBuilder::forAdjustment($tenantId, $row['source_id'])] = $index;
            }
        }
        $lines = $this->statements($tenantId, $vendorId, $currencyId)->where('s.closed_at', '<=', $asOf)
            ->join('settlement_lines as l', function (JoinClause $join): void {
                $join->on('l.settlement_id', '=', 's.id')->on('l.tenant_id', '=', 's.tenant_id')
                    ->on('l.vendor_id', '=', 's.vendor_id')->on('l.currency_id', '=', 's.currency_id');
            })->whereIn('l.source_event_key', array_keys($keys))
            ->get(['l.id', 'l.settlement_id', 'l.source_event_key']);

        $links = [];
        foreach ($lines as $line) {
            $links[$keys[$line->source_event_key]] = ['settlement_id' => (int) $line->settlement_id, 'line_id' => (int) $line->id];
        }

        return $links;
    }
}
