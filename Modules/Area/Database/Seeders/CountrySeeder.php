<?php

declare(strict_types=1);

namespace Modules\Area\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Area\App\Models\Country;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Currency\App\Models\Currency;

class CountrySeeder extends Seeder
{
    /** Countries left active after seeding (Egypt, Saudi Arabia, US). */
    private const ACTIVE_COUNTRIES = ['EG', 'SA', 'US'];

    use ReportsSeederStatistics;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $filePath = database_path('data/countries.json');
        $batchSize = 100;

        $countries = json_decode((string) file_get_contents($filePath), true);

        if (! is_array($countries)) {
            $this->command?->error('CountrySeeder: countries.json could not be decoded.');

            return;
        }

        $currencyIdsByCode = Currency::query()
            ->pluck('id', 'code')
            ->mapWithKeys(fn ($id, $code) => [strtoupper((string) $code) => (int) $id])
            ->all();

        $linked = 0;
        $unlinked = 0;

        collect($countries)
            ->chunk($batchSize)
            ->each(function ($chunk) use ($currencyIdsByCode, &$linked, &$unlinked) {
                foreach ($chunk as $country) {
                    $currencyCode = strtoupper(trim((string) ($country['currency'] ?? '')));
                    $currencyId = $currencyIdsByCode[$currencyCode] ?? null;

                    if ($currencyId !== null) {
                        $linked++;
                    } else {
                        $unlinked++;
                    }

                    Country::updateOrCreate(
                        ['code' => $country['iso2']],
                        [
                            'is_active' => in_array($country['iso2'], self::ACTIVE_COUNTRIES, true) ? 1 : 0,
                            'phone_code' => $country['phone_code'],
                            // First IANA zone wins for multi-zone countries —
                            // it is the tenant timezone default, not a
                            // geolocation feature.
                            'timezone' => $country['timezones'][0]['zoneName'] ?? null,
                            'longitude' => $country['longitude'],
                            'latitude' => $country['latitude'],
                            'currency_id' => $currencyId,
                            'ar' => ['name' => $country['translations']['ar'] ?? $country['name']],
                            'en' => ['name' => $country['translations']['en'] ?? $country['name']],
                        ]
                    );
                }
            });

        $this->seedStatistics('CountrySeeder', [
            'Countries from JSON' => count($countries),
            'Rows in countries' => Country::count(),
            'Linked to currency' => $linked,
            'Without currency' => $unlinked,
        ]);
    }
}
