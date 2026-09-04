<?php

declare(strict_types=1);

namespace Modules\Currency\Database\Seeders;

use Illuminate\Database\Seeder;

class CurrencyDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(CurrencySeeder::class);
    }
}
