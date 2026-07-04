<?php

namespace Modules\ShippingProvider\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ShippingProviderDatabaseSeeder extends Seeder
{
    /**
     * Seed the global carrier catalog with the default manual driver plus a
     * placeholder for a real carrier. Idempotent — uses updateOrInsert on
     * the unique `code` so re-running the seeder is safe.
     */
    public function run(): void
    {
        $now = now();

        $providers = [
            [
                'code' => 'manual',
                'name' => 'Manual / Tenant-Owned',
                'status' => 1,
                'supports_labels' => 1,
                'supports_tracking' => 1,
            ],
            [
                'code' => 'aramex',
                'name' => 'Aramex (placeholder)',
                'status' => 1,
                'supports_labels' => 0,
                'supports_tracking' => 1,
            ],
            [
                'code' => 'dhl',
                'name' => 'DHL Express (placeholder)',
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
                ]),
            );
        }
    }
}
