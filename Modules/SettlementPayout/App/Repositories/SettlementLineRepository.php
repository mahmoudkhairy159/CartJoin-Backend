<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Commission\App\DTOs\SettlementSourceSelection;
use Modules\Commission\App\Enums\CommissionAdjustmentType;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\SettlementPayout\App\Contracts\SettlementLineRepositoryInterface;
use Modules\SettlementPayout\App\Enums\SettlementLineType;
use Modules\SettlementPayout\App\Models\SettlementLine;

class SettlementLineRepository extends CustomBaseRepository implements SettlementLineRepositoryInterface
{
    public function postedSourceSelection(int $tenantId, int $vendorId, int $currencyId): SettlementSourceSelection
    {
        $lines = DB::table('settlement_lines as posted')->join('settlements as closed', function ($join): void {
            $join->on('closed.id', '=', 'posted.settlement_id')->on('closed.tenant_id', '=', 'posted.tenant_id')
                ->on('closed.vendor_id', '=', 'posted.vendor_id')->on('closed.currency_id', '=', 'posted.currency_id');
        })->where('posted.tenant_id', $tenantId)->where('posted.vendor_id', $vendorId)
            ->where('posted.currency_id', $currencyId)->whereNotNull('closed.closed_at')->whereNotNull('posted.source_event_key');

        $adjustments = (clone $lines)->where('posted.source_type', 'manual_adjustment')->where('posted.line_type', SettlementLineType::MANUAL_ADJUSTMENT->value)
            ->join('commission_adjustments as adjustment', function ($join): void {
                $join->on('adjustment.id', '=', 'posted.source_id')->on('adjustment.tenant_id', '=', 'posted.tenant_id')
                    ->on('adjustment.vendor_id', '=', 'posted.vendor_id')->on('adjustment.currency_id', '=', 'posted.currency_id')
                    ->on('adjustment.amount', '=', 'posted.amount');
            })->whereNotIn('adjustment.type', CommissionAdjustmentType::systemOnly())->select('adjustment.id');

        $reversals = (clone $lines)->where('posted.source_type', 'commission_reversal')
            ->where('posted.line_type', SettlementLineType::COMMISSION->value)->join('commission_adjustments as reversal', function ($join): void {
                $join->on('reversal.id', '=', 'posted.source_id')->on('reversal.tenant_id', '=', 'posted.tenant_id')
                    ->on('reversal.vendor_id', '=', 'posted.vendor_id')->on('reversal.currency_id', '=', 'posted.currency_id');
            })->whereIn('reversal.type', CommissionAdjustmentType::systemOnly())->where('reversal.amount', '<', 0)
            ->whereRaw('posted.amount = -reversal.amount')->selectRaw('1');

        // Funded refunds can have additional seller debits and rounding dependencies.
        // Leave those and uncertain historical entries in the existing repair path.
        $refunds = (clone $lines)->where('posted.source_type', 'refund')->where('posted.line_type', SettlementLineType::REFUND->value)
            ->join('refund_items as captured_item', 'captured_item.id', '=', 'posted.source_id')
            ->join('refunds as captured_refund', function ($join): void {
                $join->on('captured_refund.id', '=', 'captured_item.refund_id')->on('captured_refund.tenant_id', '=', 'posted.tenant_id')
                    ->on('captured_refund.currency_id', '=', 'posted.currency_id');
            })->join('order_item_commissions as original', function ($join): void {
                $join->on('original.order_item_id', '=', 'captured_item.order_item_id')->on('original.tenant_id', '=', 'posted.tenant_id')
                    ->on('original.order_id', '=', 'captured_refund.order_id')->on('original.vendor_id', '=', 'posted.vendor_id')
                    ->on('original.currency_id', '=', 'posted.currency_id');
            })->where('captured_refund.status', RefundStatus::SUCCEEDED->value)->whereNotNull('original.settled_at')
            ->whereRaw('posted.amount = -(captured_item.amount + captured_item.tax_amount)')
            ->whereNull('original.base_components->tenant_coupon_funding')->whereNull('original.base_components->tenant_price_list_funding')
            ->where(fn (Builder $covered) => $covered->where('original.commission_amount', '=', 0)->orWhereExists(
                $reversals->whereColumn('reversal.refund_id', 'captured_refund.id')->whereColumn('reversal.order_item_id', 'captured_item.order_item_id')
                    ->whereColumn('reversal.order_item_commission_id', 'original.id'),
            ))->select('captured_item.id');

        return new SettlementSourceSelection($refunds, $adjustments);
    }

    public function carryConsumed(int $tenantId, int $settlementId): bool
    {
        return SettlementLine::query()->where('tenant_id', $tenantId)->where('source_type', 'carry_forward')
            ->where('source_id', $settlementId)->where('settlement_id', '!=', $settlementId)->exists();
    }

    public function listForSettlement(int $tenantId, int $vendorId, int $currencyId, int $settlementId, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return SettlementLine::query()
            ->where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId)
            ->where('currency_id', $currencyId)
            ->where('settlement_id', $settlementId)
            ->filter(array_intersect_key($filters, array_flip(['lineType', 'search'])))
            ->with('currency')
            ->orderBy('effective_at')
            ->orderBy('id')
            ->paginate(max(1, min(100, $perPage)));
    }

    public function amountsForSettlement(int $tenantId, int $settlementId): LazyCollection
    {
        return SettlementLine::query()
            ->where('tenant_id', $tenantId)
            ->where('settlement_id', $settlementId)
            ->select(['id', 'line_type', 'amount'])
            ->lazyById(1000);
    }

    public function model(): string
    {
        return SettlementLine::class;
    }

    protected function fileFields(): array
    {
        return [];
    }

    /**
     * Does a line with this deterministic source-event key already exist for
     * the tenant? (generation idempotency control — REQ-058-003).
     */
    public function existsForSourceKey(int $tenantId, string $sourceEventKey): bool
    {
        return SettlementLine::where('tenant_id', $tenantId)
            ->where('source_event_key', $sourceEventKey)
            ->exists();
    }

    /** @return array<string, SettlementLine> */
    public function acceptedSources(int $tenantId, array $sourceKeys): array
    {
        $accepted = [];
        foreach (array_chunk(array_unique($sourceKeys), 500) as $keys) {
            foreach (SettlementLine::query()->where('tenant_id', $tenantId)->whereIn('source_event_key', $keys)
                ->get(['source_event_key', 'source_type', 'source_id', 'vendor_id', 'currency_id', 'amount']) as $line) {
                $accepted[$line->source_event_key] = $line;
            }
        }

        return $accepted;
    }

    public function findCarryForwardForConsumption(int $tenantId, int $vendorId, int $currencyId, ?int $beforePeriodEnd = null): ?SettlementLine
    {
        $query = SettlementLine::where('tenant_id', $tenantId)
            ->where('vendor_id', $vendorId)
            ->where('currency_id', $currencyId)
            ->where('line_type', SettlementLineType::CARRY_FORWARD->value)
            ->whereNull('original_settlement_line_id');

        if ($beforePeriodEnd !== null) {
            $query->where('effective_at', '<', $beforePeriodEnd);
        }

        return $query->orderBy('effective_at')->lockForUpdate()->first();
    }

    public function forSettlement(int $tenantId, int $settlementId): array
    {
        return SettlementLine::where('tenant_id', $tenantId)
            ->where('settlement_id', $settlementId)
            ->orderBy('id')
            ->get()
            ->all();
    }
}
