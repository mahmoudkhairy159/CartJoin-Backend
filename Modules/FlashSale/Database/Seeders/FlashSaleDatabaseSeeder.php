<?php

declare(strict_types=1);

namespace Modules\FlashSale\Database\Seeders;

use Illuminate\Database\Seeder;

class FlashSaleDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(FlashSaleSeeder::class);
    }
}
