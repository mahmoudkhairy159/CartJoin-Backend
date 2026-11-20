<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Queries;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\App\Enums\WalletAccountStatus;
use Modules\Wallet\App\Enums\WalletLedgerEntryType;

/** Financial history at a completed UTC second, using retained source watermarks on queued exports. */
final class WalletHistoryQuery
{
    public function bounds(int $tenant): array
    {
        $bounds = [];
        foreach (['ledger' => 'wallet_ledger_entries', 'account' => 'wallet_accounts', 'hold' => 'wallet_holds',
            'audit' => 'wallet_audit_events', 'case' => 'wallet_reconciliation_cases', 'event' => 'wallet_reconciliation_case_events',
            'run' => 'wallet_reconciliation_runs'] as $key => $table) {
            $bounds[$key.'_through_id'] = (int) DB::table($table)->where('tenant_id', $tenant)->max('id');
        }

        return $bounds;
    }

    public function cutoff(array $filters, bool $completedSecond = false): CarbonImmutable
    {
        // Operational tables record whole seconds. Do not mix future writes from the current second into a queued report.
        $latest = CarbonImmutable::now('UTC');
        if ($completedSecond) {
            $latest = $latest->startOfSecond()->subSecond();
        }
        $requested = isset($filters['cutoff_at']) ? CarbonImmutable::parse($filters['cutoff_at'], 'UTC')->utc() : $latest;
        $cutoff = $requested->min($latest);

        return isset($filters['date_to']) ? CarbonImmutable::parse($filters['date_to'], 'UTC')->endOfDay()->min($cutoff) : $cutoff;
    }

    public function accounts(int $tenant, array $filters, CarbonImmutable $cutoff): Builder
    {
        $query = DB::table('wallet_accounts as a')->where('a.tenant_id', $tenant)->where('a.created_at', '<=', $cutoff)
            ->when(isset($filters['account_through_id']), fn ($q) => $q->where('a.id', '<=', $filters['account_through_id']))
            ->when(isset($filters['currency_id']), fn ($q) => $q->where('a.currency_id', $filters['currency_id']))
            ->select('a.id', 'a.public_id', 'a.user_id', 'a.currency_id');
        $status = DB::table('wallet_audit_events as e')->whereColumn('e.tenant_id', 'a.tenant_id')
            ->whereColumn('e.wallet_account_id', 'a.id')->where('e.action', 'like', 'wallet.account.%')
            ->whereNotNull('e.after_status')->where('e.occurred_at', '<=', $cutoff)
            ->when(isset($filters['audit_through_id']), fn ($q) => $q->where('e.id', '<=', $filters['audit_through_id']))
            ->selectRaw('(e.after_status + 0)')->orderByDesc('e.occurred_at')->orderByDesc('e.id')->limit(1);
        $baseline = DB::table('wallet_report_status_baselines as b')->whereColumn('b.tenant_id', 'a.tenant_id')
            ->where('b.source_kind', 1)->whereColumn('b.source_id', 'a.id');
        // A pre-cutover status without evidence stays null. New accounts start ACTIVE.
        $fallback = (clone $baseline)->where('b.observed_at', '<=', $cutoff)->select('b.status');
        return $query->selectRaw('COALESCE(('.$status->toSql().'), ('.$fallback->toSql().'), CASE WHEN NOT EXISTS ('.$baseline->selectRaw('1')->toSql().') THEN ? END) AS status', [
            ...$status->getBindings(), ...$fallback->getBindings(), ...$baseline->getBindings(), WalletAccountStatus::ACTIVE->value,
        ]);
    }

    public function accountBalances(int $tenant, array $filters, CarbonImmutable $cutoff): Builder
    {
        $accounts = $this->accounts($tenant, $filters, $cutoff);
        $entryTypes = implode(',', WalletLedgerEntryType::creditValues());
        $ledger = DB::table('wallet_ledger_entries as l')->where('l.tenant_id', $tenant)->whereColumn('l.wallet_account_id', 'a.id')
            ->whereColumn('l.currency_id', 'a.currency_id')->where('l.created_at', '<=', $cutoff)
            ->when(isset($filters['ledger_through_id']), fn ($q) => $q->where('l.id', '<=', $filters['ledger_through_id']))
            ->selectRaw("COALESCE(SUM(CASE WHEN l.entry_type IN ($entryTypes) THEN l.amount ELSE -l.amount END),0)");
        $held = $this->holds($tenant, $filters, $cutoff)->whereColumn('wallet_account_id', 'a.id')
            ->whereColumn('currency_id', 'a.currency_id')->selectRaw('COALESCE(SUM(amount),0)');

        return $accounts->selectSub($ledger, 'balance')->selectSub($held, 'held_balance')
            ->selectRaw('? AS cutoff_at', [$cutoff->toIso8601String()])
            ->when(isset($filters['date_from']), fn ($q) => $q->whereDate('a.created_at', '>=', $filters['date_from']));
    }

    public function holds(int $tenant, array $filters, CarbonImmutable $cutoff): Builder
    {
        return DB::table('wallet_holds')->where('tenant_id', $tenant)->where('created_at', '<=', $cutoff)
            ->when(isset($filters['hold_through_id']), fn ($q) => $q->where('id', '<=', $filters['hold_through_id']))
            ->where(fn ($q) => $q->where('status', 1)->orWhere('captured_at', '>', $cutoff)
                ->orWhere('released_at', '>', $cutoff)->orWhere('expired_at', '>', $cutoff)
                ->orWhere(fn ($parent) => $parent->where('status', 5)->where('updated_at', '>', $cutoff)));
    }

    public function caseCounts(int $tenant, int $currency, array $filters, CarbonImmutable $cutoff): object
    {
        $timeline = DB::table('wallet_reconciliation_case_events as e')->whereColumn('e.tenant_id', 'c.tenant_id')
            ->whereColumn('e.case_id', 'c.id')->where('e.created_at', '<=', $cutoff)
            ->when(isset($filters['event_through_id']), fn ($q) => $q->where('e.id', '<=', $filters['event_through_id']))
            ->selectRaw("CASE WHEN e.action IN ('dismiss','verify','resolve') THEN 0 ELSE 1 END")
            ->orderByDesc('e.created_at')->orderByDesc('e.id')->limit(1);
        $base = DB::table('wallet_report_status_baselines as b')->whereColumn('b.tenant_id', 'c.tenant_id')
            ->where('b.source_kind', 2)->whereColumn('b.source_id', 'c.id')->where('b.observed_at', '<=', $cutoff)
            ->selectRaw('CASE WHEN b.status IN (1,2) THEN 1 ELSE 0 END');
        $rows = DB::table('wallet_reconciliation_cases as c')->leftJoin('wallet_accounts as a', function ($join): void {
            $join->on('a.id', '=', 'c.wallet_account_id')->on('a.tenant_id', '=', 'c.tenant_id');
        })->leftJoin('orders as o', function ($join): void {
            $join->on('o.id', '=', 'c.evidence->order_id')->on('o.tenant_id', '=', 'c.tenant_id')->whereNull('c.wallet_account_id');
        })->where('c.tenant_id', $tenant)->whereRaw('COALESCE(a.currency_id, o.currency_id) = ?', [$currency])
            ->where('c.detected_at', '<=', $cutoff)
            ->when(isset($filters['case_through_id']), fn ($q) => $q->where('c.id', '<=', $filters['case_through_id']))
            ->selectRaw('COALESCE(('.$timeline->toSql().'), ('.$base->toSql().')) AS is_open', [...$timeline->getBindings(), ...$base->getBindings()]);

        return DB::query()->fromSub($rows, 'states')->selectRaw('COALESCE(SUM(is_open),0) AS open_count, COUNT(*) - COUNT(is_open) AS unknown_count')->first();
    }
}
