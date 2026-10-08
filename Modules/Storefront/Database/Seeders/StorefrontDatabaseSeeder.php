<?php

declare(strict_types=1);

namespace Modules\Storefront\Database\Seeders;

use Illuminate\Database\Seeder;

class StorefrontDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(StorefrontSeeder::class);
        $this->call(StorefrontContentSeeder::class);
    }
}
