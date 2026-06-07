<?php

namespace Modules\Core\Database\Seeders;

use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;

class ContactMessageSeeder extends Seeder
{
    use ReportsSeederStatistics;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // $this->call([]);

        $this->seedStatistics('ContactMessageSeeder', [
            'Status' => 'no-op (empty seeder)',
        ]);
    }
}
