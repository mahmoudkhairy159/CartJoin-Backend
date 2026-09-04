<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Currency\App\Models\Currency;
use Modules\SettlementPayout\App\Enums\SettlementCadence;
use Modules\SettlementPayout\App\Models\TenantVendorSettlementSetting;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Models\TenantVendor;

/**
 * Monthly settlement settings (Africa/Cairo) for approved tenant–vendor links.
 */
class SettlementPayoutSeeder extends Seeder
{
    use ReportsSeederStatistics;

    public function run(): void
    {
        $egpId = Currency::query()->where('code', 'EGP')->value('id');
        $links = TenantVendor::query()->limit(50)->get(['tenant_id', 'vendor_id']);

        if ($links->isEmpty() || $egpId === null) {
            $this->command?->warn('SettlementPayoutSeeder: tenant_vendors or EGP missing.');

            return;
        }

        $created = 0;

        foreach ($links as $link) {
            $row = TenantVendorSettlementSetting::withoutGlobalScopes()->firstOrCreate(
                [
                    'tenant_id' => $link->tenant_id,
                    'vendor_id' => $link->vendor_id,
                ],
                [
                    'currency_id' => $egpId,
                    'cadence' => SettlementCadence::MONTHLY->value,
                    'timezone' => 'Africa/Cairo',
                    'closing_day' => 28,
                    'payout_delay_days' => 7,
                    'minimum_payout_amount' => '500.00',
                    'is_enabled' => 1,
                ]
            );

            if ($row->wasRecentlyCreated) {
                $created++;
            }
        }

        $this->seedStatistics('SettlementPayoutSeeder', [
            'Links considered' => $links->count(),
            'Settings created' => $created,
            'Tenants in DB' => Tenant::count(),
        ]);
    }
}
