<?php

declare(strict_types=1);

namespace Modules\Shipping\Database\Seeders;

use Illuminate\Database\Seeder;

class ShippingDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(ShippingSeeder::class);
    }
}
