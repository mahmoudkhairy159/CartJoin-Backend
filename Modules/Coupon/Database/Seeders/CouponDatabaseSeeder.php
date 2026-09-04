<?php

declare(strict_types=1);

namespace Modules\Coupon\Database\Seeders;

use Illuminate\Database\Seeder;

class CouponDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(CouponSeeder::class);
    }
}
