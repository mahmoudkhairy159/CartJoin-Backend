<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Queries;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\App\Enums\WalletAdjustmentStatus;
use Modules\Wallet\App\Enums\WalletHoldStatus;
use Modules\Wallet\App\Support\Money;

/**
 * What is pressing on held funds right now.
 *
 * `total_held` on the overview is a single number with no shape: it cannot say
 * whether the money is about to be captured, about to expire, or stuck behind
 * a hold the sweeper should already have released. This query answers that.
 *
 * `overdue` is an ACTIVE hold whose `expires_at` is already in the past — the
 * expiry sweep has not caught up, so the funds are held with no live claim.
 */
final class WalletHoldPressureQuery
{
    /**
     * @return array<string, mixed>
     */
    public function execute(?int $tenantId = null, ?int $currencyId = null): array
    {
        $now = Carbon::now();

        $holds = fn () => DB::table('wallet_holds')
            ->when($tenantId, fn ($query, $id) => $query->where('tenant_id', (int) $id))
            ->when($currencyId, fn ($query, $id) => $query->where('currency_id', (int) $id))
            ->where('status', WalletHoldStatus::ACTIVE->value);

        $active = $holds()->selectRaw('COUNT(*) as holds, SUM(amount) as amount')->first();
        $expiring = $holds()
            ->whereBetween('expires_at', [$now, $now->copy()->addDay()])
            ->selectRaw('COUNT(*) as holds, SUM(amount) as amount')
            ->first();
        $overdue = $holds()
            ->where('expires_at', '<', $now)
            ->selectRaw('COUNT(*) as holds, SUM(amount) as amount')
            ->first();

        $pending = DB::table('wallet_adjustment_requests')
            ->when($tenantId, fn ($query, $id) => $query->where('tenant_id', (int) $id))
            ->when($currencyId, fn ($query, $id) => $query->where('currency_id', (int) $id))
            ->where('status', WalletAdjustmentStatus::PENDING->value)
            ->selectRaw('COUNT(*) as requests, SUM(amount) as amount')
            ->first();

        return [
            'active_holds' => (int) ($active->holds ?? 0),
            'active_amount' => self::money($active->amount ?? null),
            'expiring_24h' => (int) ($expiring->holds ?? 0),
            'expiring_24h_amount' => self::money($expiring->amount ?? null),
            'overdue' => (int) ($overdue->holds ?? 0),
            'overdue_amount' => self::money($overdue->amount ?? null),
            'pending_adjustments' => (int) ($pending->requests ?? 0),
            'pending_adjustment_amount' => self::money($pending->amount ?? null),
        ];
    }

    private static function money(mixed $value): string
    {
        $amount = $value === null || $value === '' ? '0' : (string) $value;

        return Money::normalize($amount);
    }
}
