<?php

declare(strict_types=1);

namespace Modules\Promotion\Database\Seeders;

use Illuminate\Database\Seeder;

class PromotionDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(PromotionSeeder::class);
    }
}
