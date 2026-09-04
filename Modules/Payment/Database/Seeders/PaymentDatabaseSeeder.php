<?php

declare(strict_types=1);

namespace Modules\Payment\Database\Seeders;

use Illuminate\Database\Seeder;

class PaymentDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            PaymentGatewaySeeder::class,
            PaymentSeeder::class,
        ]);
    }
}
