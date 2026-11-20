<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Queries;

use Illuminate\Support\Facades\DB;
use Modules\Tenant\App\Models\Tenant;
use Modules\Wallet\App\Support\Money;

/**
 * The largest wallet balances in scope — concentration risk, at a glance.
 *
 * **Deliberately does not join `users`.** A platform-finance screen has no
 * business rendering a customer's name or email; the account's `public_id` is
 * the identifier an operator actually needs (it is what the compliance
 * freeze endpoint takes) and tenant + currency is enough context to act on.
 */
final class WalletTopBalancesQuery
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function execute(?int $tenantId = null, ?int $currencyId = null, int $limit = 5): array
    {
        $rows = DB::table('wallet_accounts as accounts')
            ->join('currencies', 'currencies.id', '=', 'accounts.currency_id')
            ->when($tenantId, fn ($query, $id) => $query->where('accounts.tenant_id', (int) $id))
            ->when($currencyId, fn ($query, $id) => $query->where('accounts.currency_id', (int) $id))
            ->orderByDesc('accounts.balance')
            ->orderBy('accounts.id')
            ->limit(max(1, $limit))
            ->select([
                'accounts.public_id',
                'accounts.tenant_id',
                'accounts.balance',
                'accounts.held_balance',
                'accounts.status',
                'currencies.code as currency_code',
            ])
            ->get();

        // Tenant display names live in the translation relation, not on the
        // tenants table, so they are resolved through the model rather than
        // joined — the same treatment `DashboardRepository` uses.
        $names = Tenant::query()
            ->whereIn('id', $rows->pluck('tenant_id')->unique()->all())
            ->with('translations:tenant_id,locale,name')
            ->get(['id'])
            ->keyBy('id');

        return $rows->map(fn (object $row): array => [
            'public_id' => $row->public_id === null ? null : (string) $row->public_id,
            'tenant_id' => (int) $row->tenant_id,
            'tenant_name' => $names->get($row->tenant_id)?->name,
            'currency_code' => (string) $row->currency_code,
            'balance' => Money::normalize((string) $row->balance),
            'held_balance' => Money::normalize((string) $row->held_balance),
            'status' => (int) $row->status,
        ])->all();
    }
}
