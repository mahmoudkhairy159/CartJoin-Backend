<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Repositories;

use Illuminate\Support\Facades\DB;
use Modules\SettlementPayout\App\Contracts\SettlementCurrencyRepositoryInterface;
use Modules\SettlementPayout\App\Enums\SettlementCadence;
use Modules\SettlementPayout\App\Models\Settlement;
use Modules\SettlementPayout\App\Models\TenantVendorSettlementSetting;

class SettlementCurrencyRepository implements SettlementCurrencyRepositoryInterface
{
    public function existsForId(int $currencyId): bool
    {
        return DB::table('currencies')->where('id', $currencyId)->exists();
    }

    public function retire(TenantVendorSettlementSetting $setting): void
    {
        DB::table('settlement_currency_wind_downs')->updateOrInsert([
            'tenant_id' => $setting->tenant_id,
            'vendor_id' => $setting->vendor_id,
            'currency_id' => $setting->currency_id,
        ], [
            'timezone' => $setting->timezone,
            'payout_delay_days' => $setting->payout_delay_days,
            'retired_at' => now(),
        ]);
    }

    public function windDownTerms(TenantVendorSettlementSetting $setting, int $currencyId): ?array
    {
        $retired = DB::table('settlement_currency_wind_downs')->where('tenant_id', $setting->tenant_id)
            ->where('vendor_id', $setting->vendor_id)->where('currency_id', $currencyId)->first();

        // A closed same-currency statement proves legacy usage before this table existed.
        $legacy = $retired === null ? Settlement::query()->where('tenant_id', $setting->tenant_id)
            ->where('vendor_id', $setting->vendor_id)->where('currency_id', $currencyId)
            ->whereNotNull('closed_at')->orderByDesc('closed_at')->orderByDesc('id')->first() : null;
        if ($retired === null && $legacy === null) {
            return null;
        }

        $snapshot = $legacy?->settings_snapshot ?? [];
        if ((int) ($snapshot['currency_id'] ?? 0) !== $currencyId) {
            $snapshot = [];
        }

        return [
            'cadence' => SettlementCadence::MANUAL->value,
            'closing_day' => null,
            'timezone' => $retired?->timezone ?? $snapshot['timezone'] ?? $setting->timezone,
            'payout_delay_days' => (int) ($retired?->payout_delay_days ?? $snapshot['payout_delay_days'] ?? $setting->payout_delay_days),
            'minimum_payout_amount' => '0.00',
            'currency_id' => $currencyId,
            'wind_down' => true,
        ];
    }
}
