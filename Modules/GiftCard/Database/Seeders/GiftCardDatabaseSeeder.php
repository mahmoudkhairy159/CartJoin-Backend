<?php

declare(strict_types=1);

namespace Modules\GiftCard\Database\Seeders;

use Illuminate\Database\Seeder;

class GiftCardDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(GiftCardSeeder::class);
    }
}
