<?php

declare(strict_types=1);

namespace Modules\Vendor\Database\Seeders;

use Illuminate\Database\Seeder;

class VendorDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            VendorSeeder::class,
            TenantVendorSeeder::class,
            VendorAddressSeeder::class,
            VendorPayoutAccountSeeder::class,
        ]);
    }
}
