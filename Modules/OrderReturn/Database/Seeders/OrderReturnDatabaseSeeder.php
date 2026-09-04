<?php

declare(strict_types=1);

namespace Modules\OrderReturn\Database\Seeders;

use Illuminate\Database\Seeder;

class OrderReturnDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(OrderReturnSeeder::class);
    }
}
