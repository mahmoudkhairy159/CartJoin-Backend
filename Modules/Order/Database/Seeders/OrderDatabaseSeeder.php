<?php

declare(strict_types=1);

namespace Modules\Order\Database\Seeders;

use Illuminate\Database\Seeder;

class OrderDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(OrderSeeder::class);
    }
}
