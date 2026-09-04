<?php

declare(strict_types=1);

namespace Modules\Loyalty\Database\Seeders;

use Illuminate\Database\Seeder;

class LoyaltyDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(LoyaltySeeder::class);
    }
}
