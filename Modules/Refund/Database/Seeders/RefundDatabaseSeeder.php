<?php

declare(strict_types=1);

namespace Modules\Refund\Database\Seeders;

use Illuminate\Database\Seeder;

class RefundDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RefundSeeder::class);
    }
}
