<?php

declare(strict_types=1);

namespace Modules\Tax\Database\Seeders;

use Illuminate\Database\Seeder;

class TaxDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(TaxSeeder::class);
    }
}
