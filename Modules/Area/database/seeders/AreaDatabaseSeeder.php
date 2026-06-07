<?php

namespace Modules\Area\database\seeders;

use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;

class AreaDatabaseSeeder extends Seeder
{
    use ReportsSeederStatistics;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $seeders = [
            // CountrySeeder::class,
            // StateSeeder::class,
            // CitySeeder::class,
        ];
        $this->call($seeders);

        $this->seedStatistics('AreaDatabaseSeeder', [
            'Child seeder classes invoked' => count($seeders),
        ]);
    }
}
