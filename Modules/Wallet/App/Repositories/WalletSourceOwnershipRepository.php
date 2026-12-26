<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Repositories;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\App\Contracts\WalletSourceOwnershipRepositoryInterface;

/** Only inspect records belonging to the current tenant. A foreign owner is indistinguishable from a missing one. */
final class WalletSourceOwnershipRepository implements WalletSourceOwnershipRepositoryInterface
{
    public const TABLES = ['wallet_ledger_entries', 'wallet_holds', 'order_wallet_payments', 'wallet_adjustment_requests',
        'wallet_refund_effects', 'order_wallet_payment_allocations', 'wallet_cashback_grants', 'refunds'];

    public function limits(int $tenant): array
    {
        $limits = [];
        foreach (self::TABLES as $table) {
            $limits[$table] = (int) DB::table($table)->where('tenant_id', $tenant)->max('id');
        }

        return $limits;
    }

    private function owner(string $table, int $tenant): Builder
    {
        $owner = DB::table('wallet_accounts as a')->where('a.tenant_id', $tenant)->select('a.id');

        return match ($table) {
            'order_wallet_payment_allocations' => $owner->join('order_wallet_payments as p', 'p.wallet_account_id', '=', 'a.id')
                ->where('p.tenant_id', $tenant)->whereColumn('p.id', 's.order_wallet_payment_id'),
            'wallet_cashback_grants' => $owner->whereColumn('a.user_id', 's.user_id')->whereColumn('a.currency_id', 's.currency_id'),
            'refunds' => $owner->join('orders as o', 'o.user_id', '=', 'a.user_id')->where('o.tenant_id', $tenant)
                ->whereColumn('o.id', 's.order_id')->whereColumn('a.currency_id', 's.currency_id')->whereColumn('o.currency_id', 's.currency_id'),
            default => $owner->whereColumn('a.id', 's.wallet_account_id'),
        };
    }

    private function sources(string $table, int $tenant): Builder
    {
        if (! in_array($table, self::TABLES, true)) {
            throw new \InvalidArgumentException('Unknown wallet source');
        }
        $rows = DB::table($table.' as s')->where('s.tenant_id', $tenant);
        if ($table === 'wallet_cashback_grants') {
            $rows->where(fn ($q) => $q->where('s.posted_amount', '>', 0)->orWhere('s.status', 3));
        } elseif ($table === 'refunds') {
            $rows->where('s.status', 3)->where(fn ($q) => $q->where('s.destination', 2)->orWhere('s.funding_rail', 2));
        }

        return $rows;
    }

    public function missing(string $table, int $tenant, int $cursor, int $limit): array
    {
        return $this->sources($table, $tenant)->where('s.id', '>', $cursor)->where('s.id', '<=', $limit)
            ->whereNotExists($this->owner($table, $tenant))->orderBy('s.id')->limit(50)->pluck('s.id')->all();
    }

    public function repairedAccount(string $table, int $tenant, int $row): ?int
    {
        $id = $this->sources($table, $tenant)->where('s.id', $row)->selectSub($this->owner($table, $tenant)->limit(1), 'owner')->first()?->owner;

        return $id === null ? null : (int) $id;
    }

    public function sourceTables(): array
    {
        return self::TABLES;
    }
}
