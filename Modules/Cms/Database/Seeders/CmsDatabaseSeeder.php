<?php

declare(strict_types=1);

namespace Modules\Cms\Database\Seeders;

use Illuminate\Database\Seeder;

class CmsDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(CmsSeeder::class);
    }
}
