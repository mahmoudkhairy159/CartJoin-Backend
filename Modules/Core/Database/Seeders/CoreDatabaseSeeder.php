<?php

namespace Modules\Core\Database\Seeders;

use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;

class CoreDatabaseSeeder extends Seeder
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

        $this->seedStatistics('CoreDatabaseSeeder', [
            'Child seeder classes invoked' => count($seeders),
        ]);
    }
}
