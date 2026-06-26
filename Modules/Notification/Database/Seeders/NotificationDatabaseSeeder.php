<?php

namespace Modules\Notification\Database\Seeders;

use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;

class NotificationDatabaseSeeder extends Seeder
{
    use ReportsSeederStatistics;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $seeders = [
            // NotificationSeeder::class,
        ];
        $this->call($seeders);

        $this->seedStatistics('NotificationDatabaseSeeder', [
            'Child seeder classes invoked' => count($seeders),
        ]);
    }
}
