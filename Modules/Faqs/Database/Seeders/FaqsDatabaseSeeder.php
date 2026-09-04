<?php

declare(strict_types=1);

namespace Modules\Faqs\Database\Seeders;

use Illuminate\Database\Seeder;

class FaqsDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            FaqCategorySeeder::class,
            FaqSeeder::class,
        ]);
    }
}
