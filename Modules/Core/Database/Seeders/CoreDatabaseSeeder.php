<?php

declare(strict_types=1);

namespace Modules\Core\Database\Seeders;

use Illuminate\Database\Seeder;

class CoreDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            CoreConfigSeeder::class,
            ColorSeeder::class,
            TagSeeder::class,
        ]);
    }
}
