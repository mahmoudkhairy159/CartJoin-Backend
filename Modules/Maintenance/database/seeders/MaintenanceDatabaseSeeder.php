<?php

namespace Modules\Maintenance\database\seeders;

use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;

class MaintenanceDatabaseSeeder extends Seeder
{
    use ReportsSeederStatistics;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $seeders = [
            // ServiceCenterSeeder::class,
        ];
        $this->call($seeders);

        $this->seedStatistics('MaintenanceDatabaseSeeder', [
            'Child seeder classes invoked' => count($seeders),
        ]);
    }
}
