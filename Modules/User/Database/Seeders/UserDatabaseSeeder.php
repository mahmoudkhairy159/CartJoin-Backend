<?php

namespace Modules\User\Database\Seeders;

use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;

class UserDatabaseSeeder extends Seeder
{
    use ReportsSeederStatistics;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $seeders = [
            // UserSeeder::class,
        ];
        $this->call($seeders);

        $this->seedStatistics('UserDatabaseSeeder', [
            'Child seeder classes invoked' => count($seeders),
        ]);
    }
}
