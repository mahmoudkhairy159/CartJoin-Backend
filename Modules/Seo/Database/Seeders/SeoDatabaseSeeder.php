<?php

declare(strict_types=1);

namespace Modules\Seo\Database\Seeders;

use Illuminate\Database\Seeder;

class SeoDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(SeoSeeder::class);
    }
}
