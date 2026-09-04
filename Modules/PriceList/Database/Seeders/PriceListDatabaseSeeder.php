<?php

declare(strict_types=1);

namespace Modules\PriceList\Database\Seeders;

use Illuminate\Database\Seeder;

class PriceListDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(PriceListSeeder::class);
    }
}
