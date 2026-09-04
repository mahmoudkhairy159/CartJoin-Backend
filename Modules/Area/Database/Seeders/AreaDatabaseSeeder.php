<?php

declare(strict_types=1);

namespace Modules\Area\Database\Seeders;

use Illuminate\Database\Seeder;

class AreaDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            CountrySeeder::class,
            StateSeeder::class,
            CitySeeder::class,
        ]);
    }
}
