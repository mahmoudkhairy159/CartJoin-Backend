<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Queries;

use Illuminate\Support\Facades\DB;
use Modules\Wallet\App\Support\Money;

/**
 * Posted / held / available liability split per currency.
 *
 * `platformOverview()` sums `balance` across every currency in scope, which
 * makes its three money figures a mixed-currency total the moment more than one
 * currency exists. This query is the honest breakdown behind that number: one
 * row per currency, each figure a canonical two-decimal string.
 */
final class WalletLiabilityByCurrencyQuery
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function execute(?int $tenantId = null, ?int $currencyId = null): array
    {
        $rows = DB::table('wallet_accounts as accounts')
            ->join('currencies', 'currencies.id', '=', 'accounts.currency_id')
            ->when($tenantId, fn ($query, $id) => $query->where('accounts.tenant_id', (int) $id))
            ->when($currencyId, fn ($query, $id) => $query->where('accounts.currency_id', (int) $id))
            ->groupBy('accounts.currency_id', 'currencies.code')
            ->orderByDesc(DB::raw('SUM(accounts.balance)'))
            ->select([
                'accounts.currency_id',
                'currencies.code as currency_code',
                DB::raw('SUM(accounts.balance) as posted_liability'),
                DB::raw('SUM(accounts.held_balance) as held_amount'),
                DB::raw('COUNT(*) as accounts'),
            ])
            ->get();

        return $rows->map(function (object $row): array {
            $posted = self::money($row->posted_liability);
            $held = self::money($row->held_amount);

            return [
                'currency_id' => (int) $row->currency_id,
                'currency_code' => (string) $row->currency_code,
                'posted_liability' => $posted,
                'held_amount' => $held,
                'available_liability' => Money::sub($posted, $held),
                'accounts' => (int) $row->accounts,
            ];
        })->all();
    }

    /** SUM() answers NULL on an empty group; never route money through a float. */
    private static function money(mixed $value): string
    {
        $amount = $value === null || $value === '' ? '0' : (string) $value;

        return Money::normalize($amount);
    }
}
