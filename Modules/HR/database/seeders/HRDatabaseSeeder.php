<?php

namespace Modules\HR\database\seeders;

use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;

class HRDatabaseSeeder extends Seeder
{
    use ReportsSeederStatistics;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $seeders = [];
        $this->call($seeders);

        $this->seedStatistics('HRDatabaseSeeder', [
            'Child seeder classes invoked' => count($seeders),
        ]);
    }
}
