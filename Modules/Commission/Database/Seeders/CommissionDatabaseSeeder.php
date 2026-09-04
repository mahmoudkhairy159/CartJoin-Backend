<?php

declare(strict_types=1);

namespace Modules\Commission\Database\Seeders;

use Illuminate\Database\Seeder;

class CommissionDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(CommissionSeeder::class);
    }
}
