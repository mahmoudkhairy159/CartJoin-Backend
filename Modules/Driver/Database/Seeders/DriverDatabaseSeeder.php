<?php

namespace Modules\Driver\Database\Seeders;

use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;

class DriverDatabaseSeeder extends Seeder
{
    use ReportsSeederStatistics;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $seeders = [
            // DriverSeeder::class,
        ];
        $this->call($seeders);

        $this->seedStatistics('DriverDatabaseSeeder', [
            'Child seeder classes invoked' => count($seeders),
        ]);
    }
}
