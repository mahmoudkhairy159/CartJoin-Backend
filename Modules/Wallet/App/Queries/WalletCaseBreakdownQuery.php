<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Queries;

use Illuminate\Support\Facades\DB;
use Modules\Wallet\App\Enums\WalletReconciliationSeverity;
use Modules\Wallet\App\Enums\WalletReconciliationStatus;

/**
 * Live reconciliation cases split by severity and by type, plus the age of the
 * oldest one.
 *
 * "Live" is OPEN **or** INVESTIGATING — the same pair `platformOverview()`
 * counts as `open_cases`, so this breakdown always sums back to that tile.
 *
 * The account join is a **left** join: a case can be raised with a null
 * `wallet_account_id` (an integration failure with no resolved account), and
 * an inner join would drop exactly the cases that most need attention. The
 * currency predicate is only applied when a currency was actually requested.
 */
final class WalletCaseBreakdownQuery
{
    /**
     * @return array<string, mixed>
     */
    public function execute(?int $tenantId = null, ?int $currencyId = null): array
    {
        $scope = fn () => DB::table('wallet_reconciliation_cases as cases')
            ->leftJoin('wallet_accounts as accounts', fn ($join) => $join->on('accounts.id', '=', 'cases.wallet_account_id')->on('accounts.tenant_id', '=', 'cases.tenant_id'))
            ->when($tenantId, fn ($query, $id) => $query->where('cases.tenant_id', (int) $id))
            ->when($currencyId, fn ($query, $id) => $query->where('accounts.currency_id', (int) $id))
            ->whereIn('cases.status', [
                WalletReconciliationStatus::OPEN->value,
                WalletReconciliationStatus::INVESTIGATING->value,
            ]);

        $bySeverityRows = $scope()
            ->groupBy('cases.severity')
            ->select(['cases.severity', DB::raw('COUNT(*) as cases_count')])
            ->get()
            ->keyBy(fn (object $row): int => (int) $row->severity);

        // Every severity gets a row, including the empty ones, so the chart's
        // bars keep a stable order and a stable colour across refreshes.
        $bySeverity = [];
        foreach (WalletReconciliationSeverity::cases() as $severity) {
            $bySeverity[] = [
                'severity' => $severity->value,
                'cases' => (int) ($bySeverityRows->get($severity->value)->cases_count ?? 0),
            ];
        }

        $byType = $scope()
            ->groupBy('cases.case_type')
            ->orderByDesc(DB::raw('COUNT(*)'))
            ->select(['cases.case_type', DB::raw('COUNT(*) as cases_count')])
            ->get()
            ->map(fn (object $row): array => [
                'case_type' => (int) $row->case_type,
                'cases' => (int) $row->cases_count,
            ])
            ->all();

        $oldest = $scope()->min('cases.detected_at');

        return [
            'by_severity' => $bySeverity,
            'by_type' => $byType,
            'oldest_detected_at' => $oldest === null ? null : (string) $oldest,
        ];
    }
}
