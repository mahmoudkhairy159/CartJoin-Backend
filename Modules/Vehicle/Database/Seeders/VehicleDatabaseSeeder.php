<?php

namespace Modules\Vehicle\Database\Seeders;

use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;

class VehicleDatabaseSeeder extends Seeder
{
    use ReportsSeederStatistics;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $seeders = [

        ];
        $this->call($seeders);

        $this->seedStatistics('VehicleDatabaseSeeder', [
            'Child seeder classes invoked' => count($seeders),
        ]);
    }
}
