<?php

declare(strict_types=1);

namespace Modules\Review\Database\Seeders;

use Illuminate\Database\Seeder;

class ReviewDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(ReviewSeeder::class);
    }
}
