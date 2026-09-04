<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\Database\Seeders;

use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Core\Database\Seeders\Concerns\SeedsWithUtcTimestamps;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\ShippingProvider\App\Models\TenantShippingProvider;
use Modules\Tenant\App\Models\Tenant;

/**
 * Global carrier catalog (manual, Aramex, DHL, Bosta) + tenant enablement.
 */
class ShippingProviderSeeder extends Seeder
{
    use ReportsSeederStatistics;
    use SeedsWithUtcTimestamps;

    public function run(): void
    {
        $now = $this->seedNow();

        $providers = [
            [
                'code' => 'manual',
                'name' => 'Manual / Tenant-Owned',
                'status' => 1,
                'supports_labels' => 1,
                'supports_tracking' => 1,
            ],
            [
                'code' => 'bosta',
                'name' => 'Bosta (Egypt)',
                'status' => 1,
                'supports_labels' => 1,
                'supports_tracking' => 1,
            ],
            [
                'code' => 'aramex',
                'name' => 'Aramex',
                'status' => 1,
                'supports_labels' => 0,
                'supports_tracking' => 1,
            ],
            [
                'code' => 'dhl',
                'name' => 'DHL Express',
                'status' => 1,
                'supports_labels' => 0,
                'supports_tracking' => 1,
            ],
        ];

        foreach ($providers as $provider) {
            DB::table('shipping_providers')->updateOrInsert(
                ['code' => $provider['code']],
                array_merge($provider, [
                    'created_at' => $now,
                    'updated_at' => $now,
                ])
            );
        }

        $providerIds = DB::table('shipping_providers')
            ->whereIn('code', ['manual', 'bosta'])
            ->pluck('id', 'code');

        $tenants = Tenant::query()->limit(10)->get(['id']);
        $links = 0;

        foreach ($tenants as $tenant) {
            foreach ($providerIds as $providerId) {
                $row = TenantShippingProvider::withoutGlobalScopes()->firstOrCreate(
                    [
                        'tenant_id' => $tenant->id,
                        'provider_id' => $providerId,
                    ],
                    [
                        'credentials' => null,
                        'is_active' => 1,
                        'vendor_label_purchase_enabled' => 0,
                    ]
                );

                if ($row->wasRecentlyCreated) {
                    $links++;
                }
            }
        }

        $this->seedStatistics('ShippingProviderSeeder', [
            'Catalog providers' => DB::table('shipping_providers')->count(),
            'Tenant links created' => $links,
        ]);
    }
}
