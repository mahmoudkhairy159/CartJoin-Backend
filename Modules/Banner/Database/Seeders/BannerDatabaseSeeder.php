<?php

declare(strict_types=1);

namespace Modules\Banner\Database\Seeders;

use Illuminate\Database\Seeder;

class BannerDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(BannerSeeder::class);
    }
}
