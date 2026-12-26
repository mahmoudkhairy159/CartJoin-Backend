<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Repositories;

use Illuminate\Support\Facades\DB;
use Modules\Wallet\App\Contracts\WalletOverviewRepositoryInterface;
use Modules\Wallet\App\Enums\WalletAccountStatus;
use Modules\Wallet\App\Enums\WalletReconciliationStatus;
use Modules\Wallet\App\Queries\WalletAccountStatusBreakdownQuery;
use Modules\Wallet\App\Queries\WalletCaseBreakdownQuery;
use Modules\Wallet\App\Queries\WalletHoldPressureQuery;
use Modules\Wallet\App\Queries\WalletLedgerVolumeQuery;
use Modules\Wallet\App\Queries\WalletLiabilityByCurrencyQuery;
use Modules\Wallet\App\Queries\WalletTopBalancesQuery;

/** Platform finance reads. Both optional constraints narrow the authorized scope. */
final readonly class WalletOverviewRepository implements WalletOverviewRepositoryInterface
{
    public function __construct(
        private WalletAccountStatusBreakdownQuery $statuses,
        private WalletCaseBreakdownQuery $cases,
        private WalletHoldPressureQuery $holds,
        private WalletLedgerVolumeQuery $volume,
        private WalletLiabilityByCurrencyQuery $currencies,
        private WalletTopBalancesQuery $balances,
    ) {}

    public function accountCounts(?int $tenantId, ?int $currencyId): array
    {
        $counts = DB::table('wallet_accounts')
            ->when($tenantId, fn ($query, $id) => $query->where('tenant_id', $id))
            ->when($currencyId, fn ($query, $id) => $query->where('currency_id', $id))
            ->selectRaw('COUNT(*) AS total_accounts')
            ->selectRaw('COUNT(CASE WHEN status = ? THEN 1 END) AS frozen_accounts', [WalletAccountStatus::FROZEN->value])
            ->selectRaw('COUNT(CASE WHEN status = ? THEN 1 END) AS closed_accounts', [WalletAccountStatus::CLOSED->value])
            ->first();

        return [
            'total_accounts' => (int) $counts->total_accounts,
            'frozen_accounts' => (int) $counts->frozen_accounts,
            'closed_accounts' => (int) $counts->closed_accounts,
        ];
    }

    public function openCases(?int $tenantId, ?int $currencyId): int
    {
        return DB::table('wallet_reconciliation_cases as cases')
            ->leftJoin('wallet_accounts as accounts', fn ($join) => $join->on('accounts.id', '=', 'cases.wallet_account_id')->on('accounts.tenant_id', '=', 'cases.tenant_id'))
            ->when($tenantId, fn ($query, $tenantId) => $query->where('cases.tenant_id', (int) $tenantId))
            ->when($currencyId, fn ($query, $currencyId) => $query->where('accounts.currency_id', (int) $currencyId))
            ->whereIn('cases.status', [WalletReconciliationStatus::OPEN->value, WalletReconciliationStatus::INVESTIGATING->value])
            ->count();
    }

    public function statuses(?int $tenantId, ?int $currencyId): array
    {
        return $this->statuses->execute($tenantId, $currencyId);
    }

    public function cases(?int $tenantId, ?int $currencyId): array
    {
        return $this->cases->execute($tenantId, $currencyId);
    }

    public function holds(?int $tenantId, ?int $currencyId): array
    {
        return $this->holds->execute($tenantId, $currencyId);
    }

    public function volume(?int $tenantId, ?int $currencyId, int $days): array
    {
        return $this->volume->execute($tenantId, $currencyId, $days);
    }

    public function currencies(?int $tenantId, ?int $currencyId): array
    {
        return $this->currencies->execute($tenantId, $currencyId);
    }

    public function balances(?int $tenantId, ?int $currencyId, int $limit): array
    {
        return $this->balances->execute($tenantId, $currencyId, $limit);
    }
}
