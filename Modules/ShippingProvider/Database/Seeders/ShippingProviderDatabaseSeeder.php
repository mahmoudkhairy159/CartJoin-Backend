<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\Database\Seeders;

use Illuminate\Database\Seeder;

class ShippingProviderDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(ShippingProviderSeeder::class);
    }
}
