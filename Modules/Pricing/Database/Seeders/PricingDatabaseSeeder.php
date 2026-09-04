<?php

declare(strict_types=1);

namespace Modules\Pricing\Database\Seeders;

use Illuminate\Database\Seeder;

class PricingDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(PricingSeeder::class);
    }
}
