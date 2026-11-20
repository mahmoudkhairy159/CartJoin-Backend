<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Queries;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\App\Enums\WalletLedgerEntryType;
use Modules\Wallet\App\Support\Money;

final class WalletLiabilityPeriodQuery
{
    public function execute(int $tenant, array $filters = []): array
    {
        $history = app(WalletHistoryQuery::class);
        $cutoff = $history->cutoff($filters);
        $start = isset($filters['date_from']) ? CarbonImmutable::parse($filters['date_from'], 'UTC')->startOfDay() : $cutoff->startOfMonth();
        $credits = implode(',', WalletLedgerEntryType::creditValues());
        return DB::transaction(function () use ($tenant, $filters, $start, $cutoff, $credits, $history) {
            $run = DB::table('wallet_reconciliation_runs')->where('tenant_id', $tenant)->where('status', 3)
                ->where('completed_at', '<=', $cutoff)->when(isset($filters['run_through_id']), fn ($q) => $q->where('id', '<=', $filters['run_through_id']))
                ->latest('completed_at')->orderByDesc('id')->value('public_id');
            $currencies = DB::table('wallet_accounts as a')->join('currencies as c', 'c.id', '=', 'a.currency_id')
                ->where('a.tenant_id', $tenant)->where('a.created_at', '<=', $cutoff)
                ->when(isset($filters['account_through_id']), fn ($q) => $q->where('a.id', '<=', $filters['account_through_id']))
                ->when($filters['currency_id'] ?? null, fn ($q, $id) => $q->where('a.currency_id', $id))
                ->select('c.id', 'c.code')->distinct()->orderBy('c.id')->get();
            $rows = [];
            foreach ($currencies as $currency) {
                $totals = DB::table('wallet_ledger_entries')->where('tenant_id', $tenant)->where('currency_id', $currency->id)
                    ->where('created_at', '<=', $cutoff)
                    ->when(isset($filters['ledger_through_id']), fn ($q) => $q->where('id', '<=', $filters['ledger_through_id']))
                    ->selectRaw("SUM(CASE WHEN created_at < ? THEN CASE WHEN entry_type IN ($credits) THEN amount ELSE -amount END ELSE 0 END) AS opening", [$start])
                    ->selectRaw("SUM(CASE WHEN created_at >= ? AND entry_type IN ($credits) THEN amount ELSE 0 END) AS credits", [$start])
                    ->selectRaw("SUM(CASE WHEN created_at >= ? AND entry_type NOT IN ($credits) THEN amount ELSE 0 END) AS debits", [$start])->first();
                $opening = Money::normalize((string) ($totals->opening ?? 0));
                $in = Money::normalize((string) ($totals->credits ?? 0));
                $out = Money::normalize((string) ($totals->debits ?? 0));
                $closing = Money::sub(Money::add($opening, $in), $out);
                $held = Money::normalize((string) $history->holds($tenant, $filters, $cutoff)->where('currency_id', $currency->id)->sum('amount'));
                $accounts = DB::query()->fromSub($history->accounts($tenant, [...$filters, 'currency_id' => $currency->id], $cutoff), 'states')
                    ->selectRaw('COALESCE(SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END),0) AS active_count, COUNT(*) - COUNT(status) AS unknown_count')->first();
                $cases = $history->caseCounts($tenant, (int) $currency->id, $filters, $cutoff);
                $rows[] = ['currency_id' => (int) $currency->id, 'currency_code' => $currency->code, 'opening_balance' => $opening,
                    'credits' => $in, 'debits' => $out, 'closing_balance' => $closing, 'posted_liability' => $closing, 'held_amount' => $held,
                    'available_liability' => Money::sub($closing, $held), 'active_accounts' => (int) $accounts->unknown_count === 0 ? (int) $accounts->active_count : null,
                    'unknown_account_status_count' => (int) $accounts->unknown_count,
                    'open_cases' => (int) $cases->unknown_count === 0 ? (int) $cases->open_count : null,
                    'unknown_case_status_count' => (int) $cases->unknown_count, 'as_of' => $cutoff->toIso8601String(), 'cutoff_at' => $cutoff->toIso8601String(),
                    'reconciliation_run_public_id' => $run];
            }
            return ['tenant_id' => $tenant, 'date_from' => $start->toDateString(), 'cutoff_at' => $cutoff->toIso8601String(),
                'reconciliation_run_public_id' => $run, 'rows' => $rows];
        });
    }
}
