<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\Database\Seeders;

use Illuminate\Database\Seeder;

class SettlementPayoutDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(SettlementPayoutSeeder::class);
    }
}
