<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\Database\Seeders;

use Illuminate\Database\Seeder;

class RecommendationEngineDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RecommendationEngineSeeder::class);
    }
}
