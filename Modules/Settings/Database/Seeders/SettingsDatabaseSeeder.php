<?php

declare(strict_types=1);

namespace Modules\Settings\Database\Seeders;

use Illuminate\Database\Seeder;

class SettingsDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            PlatformSettingSeeder::class,
        ]);
    }
}
