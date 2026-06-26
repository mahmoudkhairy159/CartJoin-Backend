<?php

namespace Modules\Tenant\Database\Seeders;

use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;

class TenantDatabaseSeeder extends Seeder
{
    use ReportsSeederStatistics;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $seeders = [
            // TenantSeeder::class,
        ];
        $this->call($seeders);

        $this->seedStatistics('TenantDatabaseSeeder', [
            'Child seeder classes invoked' => count($seeders),
        ]);
    }
}
