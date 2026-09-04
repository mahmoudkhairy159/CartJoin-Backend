<?php

declare(strict_types=1);

namespace Modules\Area\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Area\App\Models\State;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;

class StateSeeder extends Seeder
{
    use ReportsSeederStatistics;

    /**
     * Run the database seeds.
     */
    public function run()
    {

        $filePath = database_path('data/states.json');
        $batchSize = 100; // Adjust this to a suitable batch size

        // Read the file and decode the JSON
        $states = json_decode(file_get_contents($filePath), true);

        collect($states)
            ->chunk($batchSize)
            ->each(function ($chunk) {
                $countryCodes = $chunk->pluck('country_code')->unique();
                $countryMap = DB::table('countries')
                    ->whereIn('code', $countryCodes)
                    ->pluck('id', 'code')
                    ->toArray();

                foreach ($chunk as $state) {
                    $countryId = $countryMap[$state['country_code']] ?? null;
                    State::updateOrCreate(
                        ['country_id' => $countryId, 'code' => $state['state_code']],
                        [
                            'longitude' => $state['longitude'],
                            'latitude' => $state['latitude'],
                            'ar' => ['name' => $state['name_ar']],
                            'en' => ['name' => $state['name']],
                        ]
                    );
                }
            });

        $this->seedStatistics('StateSeeder', [
            'States from JSON' => is_array($states) ? count($states) : 0,
            'Rows in states' => State::count(),
        ]);
    }
}
