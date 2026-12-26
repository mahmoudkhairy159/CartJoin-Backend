<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Repositories;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Modules\SettlementPayout\App\Contracts\SellerBalanceRepositoryInterface;
use Modules\SettlementPayout\App\Enums\PayoutEvidenceOutcome;
use Modules\SettlementPayout\App\Enums\PayoutStatus;
use Modules\SettlementPayout\App\Enums\SettlementStatus;

class SellerBalanceRepository implements SellerBalanceRepositoryInterface
{
    public function statementRows(int $tenantId, int $vendorId, int $currencyId): iterable
    {
        return $this->statements($tenantId, $vendorId, $currencyId)
            ->leftJoin('settlement_lines as l', function (JoinClause $join): void {
                $join->on('l.settlement_id', '=', 's.id')->on('l.tenant_id', '=', 's.tenant_id');
            })->orderBy('s.id')->orderBy('l.id')->select([
                's.id as statement_id', 's.closed_at', 's.status', 's.net_amount', 'l.id as line_id',
                'l.amount', 'l.line_type', 'l.vendor_id', 'l.currency_id',
            ])->cursor();
    }

    public function payoutRows(int $tenantId, int $vendorId, int $currencyId): iterable
    {
        return DB::table('payouts as p')->where('p.tenant_id', $tenantId)->where('p.vendor_id', $vendorId)
            ->where('p.currency_id', $currencyId)
            ->where(function (Builder $query): void {
                $query->where('p.status', '<>', PayoutStatus::CANCELLED->value)
                    ->orWhere(function (Builder $cancelled): void {
                        $cancelled->where('p.status', PayoutStatus::CANCELLED->value)->where('p.transfer_cycle', '>', 0)
                            ->where(function (Builder $outcome): void {
                                $outcome->whereNull('p.evidence_outcome')->orWhere('p.evidence_outcome', '<>', PayoutEvidenceOutcome::NOT_EXECUTED->value);
                            });
                    });
            })->leftJoin('settlements as s', function (JoinClause $join): void {
                $join->on('s.id', '=', 'p.settlement_id')->on('s.tenant_id', '=', 'p.tenant_id')
                    ->on('s.vendor_id', '=', 'p.vendor_id')->on('s.currency_id', '=', 'p.currency_id');
            })->select(['p.settlement_id', 'p.status', 'p.amount', 'p.transferred_at', 's.closed_at', 's.net_amount'])->cursor();
    }

    public function payoutReturns(int $tenantId, int $vendorId, int $currencyId): iterable
    {
        return DB::table('payout_return_postings')->where('tenant_id', $tenantId)->where('vendor_id', $vendorId)
            ->where('currency_id', $currencyId)->select('amount')->cursor();
    }

    /** @return array<string, true> */
    public function postedKeys(int $tenantId, int $vendorId, int $currencyId, array $keys): array
    {
        $posted = [];
        foreach (array_chunk(array_values(array_unique($keys)), 200) as $batch) {
            $matches = $this->statements($tenantId, $vendorId, $currencyId)->whereNotNull('s.closed_at')
                ->join('settlement_lines as l', function (JoinClause $join): void {
                    $join->on('l.settlement_id', '=', 's.id')->on('l.tenant_id', '=', 's.tenant_id')
                        ->on('l.vendor_id', '=', 's.vendor_id')->on('l.currency_id', '=', 's.currency_id');
                })->whereIn('l.source_event_key', $batch)->pluck('l.source_event_key');
            foreach ($matches as $key) {
                $posted[$key] = true;
            }
        }

        return $posted;
    }

    private function statements(int $tenantId, int $vendorId, int $currencyId): Builder
    {
        return DB::table('settlements as s')->where('s.tenant_id', $tenantId)->where('s.vendor_id', $vendorId)
            ->where('s.currency_id', $currencyId)->whereNotIn('s.status', [SettlementStatus::GENERATING->value, SettlementStatus::FAILED->value]);
    }
}
