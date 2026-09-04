<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\Database\Seeders;

use Illuminate\Database\Seeder;

class TenantAdminDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            TenantAdminRoleSeeder::class,
            TenantAdminSeeder::class,
        ]);
    }
}
