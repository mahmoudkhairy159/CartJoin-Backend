<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\Database\Seeders;

use Illuminate\Database\Seeder;

class VendorAdminDatabaseSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->call([
            VendorAdminRoleSeeder::class,
            VendorAdminSeeder::class,
        ]);
    }
}
