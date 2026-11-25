<?php

declare(strict_types=1);

namespace Modules\Product\Database\Seeders;

use Illuminate\Database\Seeder;

class ProductDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(AttributeCatalogSeeder::class);
        $this->call(ProductSeeder::class);
    }
}
