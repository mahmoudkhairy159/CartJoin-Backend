<?php

declare(strict_types=1);

namespace Modules\Search\Database\Seeders;

use Illuminate\Database\Seeder;

class SearchDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(SearchSeeder::class);
    }
}
