<?php

declare(strict_types=1);

namespace Modules\Cart\Database\Seeders;

use Illuminate\Database\Seeder;

class CartDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(CartSeeder::class);
    }
}
