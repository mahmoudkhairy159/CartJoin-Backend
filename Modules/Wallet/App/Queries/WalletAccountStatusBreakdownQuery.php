<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Queries;

use Illuminate\Support\Facades\DB;
use Modules\Wallet\App\Enums\WalletAccountStatus;
use Modules\Wallet\App\Support\Money;

/**
 * Account count and liability per `WalletAccountStatus`.
 *
 * `platformOverview()` reports only `total`, `frozen` and `closed`, so ACTIVE
 * and CLOSING are invisible and silently conflated in the remainder. Every
 * case of the enum gets a row here — including the ones with no accounts — so
 * the breakdown always sums back to the total.
 */
final class WalletAccountStatusBreakdownQuery
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function execute(?int $tenantId = null, ?int $currencyId = null): array
    {
        $rows = DB::table('wallet_accounts')
            ->when($tenantId, fn ($query, $id) => $query->where('tenant_id', (int) $id))
            ->when($currencyId, fn ($query, $id) => $query->where('currency_id', (int) $id))
            ->groupBy('status')
            ->select([
                'status',
                DB::raw('COUNT(*) as accounts'),
                DB::raw('SUM(balance) as posted_liability'),
                DB::raw('SUM(held_balance) as held_amount'),
            ])
            ->get()
            ->keyBy(fn (object $row): int => (int) $row->status);

        $breakdown = [];
        foreach (WalletAccountStatus::cases() as $status) {
            $row = $rows->get($status->value);
            $breakdown[] = [
                'status' => $status->value,
                'accounts' => $row === null ? 0 : (int) $row->accounts,
                'posted_liability' => self::money($row?->posted_liability),
                'held_amount' => self::money($row?->held_amount),
            ];
        }

        return $breakdown;
    }

    private static function money(mixed $value): string
    {
        $amount = $value === null || $value === '' ? '0' : (string) $value;

        return Money::normalize($amount);
    }
}
