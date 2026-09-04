<?php

declare(strict_types=1);

namespace Modules\Vendor\Database\Seeders;

use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;
use Modules\Area\App\Models\City;
use Modules\Area\App\Models\Country;
use Modules\Area\App\Models\State;
use Modules\Vendor\App\Enums\VendorAddressType;
use Modules\Vendor\App\Models\Vendor;
use Modules\Vendor\App\Models\VendorAddress;

/**
 * Seeds at least one realistic Egyptian address per vendor via Vendor::addresses().
 *
 * Payload shape matches StoreVendorAddressRequest (Admin).
 */
class VendorAddressSeeder extends Seeder
{
    use ReportsSeederStatistics;

    public function run(): void
    {
        $vendors = Vendor::withoutGlobalScopes()->orderBy('id')->get();

        if ($vendors->isEmpty()) {
            $this->command->warn('No vendors found. Please run VendorSeeder first.');
            $this->seedStatistics('VendorAddressSeeder', [
                'Status' => 'skipped — no vendors',
            ]);

            return;
        }

        $egypt = $this->resolveEgyptGeo();
        $locations = $this->egyptianLocations();
        $created = 0;
        $existing = 0;

        foreach ($vendors->values() as $index => $vendor) {
            $location = $locations[$index % count($locations)];
            $cityMeta = $egypt['cities'][$location['city']] ?? null;

            $payload = [
                'tenant_id' => null,
                'type' => $location['type'],
                'country_id' => $egypt['country_id'],
                'state_id' => $cityMeta['state_id'] ?? $egypt['state_id'],
                'city_id' => $cityMeta['city_id'] ?? $egypt['city_id'],
                'line1' => $location['line1'],
                'line2' => $location['line2'],
                'postal_code' => $location['postal_code'],
                'phone' => $location['phone'],
            ];

            /** @var VendorAddress $address */
            $address = $vendor->addresses()->firstOrCreate(
                [
                    'vendor_id' => $vendor->id,
                    'type' => $payload['type'],
                    'line1' => $payload['line1'],
                ],
                $payload
            );

            if ($address->wasRecentlyCreated) {
                $created++;
            } else {
                $existing++;
            }
        }

        $this->seedStatistics('VendorAddressSeeder', [
            'Vendors covered' => $vendors->count(),
            'Addresses created this run' => $created,
            'Addresses already present' => $existing,
            'Egypt geo resolved' => $egypt['country_id'] ? 'yes' : 'no (Area seeders missing?)',
            'Rows in vendor_addresses' => VendorAddress::query()->count(),
        ]);
    }

    /**
     * @return list<array{
     *     city: string,
     *     type: int,
     *     line1: string,
     *     line2: string,
     *     postal_code: string,
     *     phone: string
     * }>
     */
    private function egyptianLocations(): array
    {
        return [
            [
                'city' => 'Cairo',
                'type' => VendorAddressType::OFFICE->value,
                'line1' => '12 Teseen Street, Fifth Settlement, New Cairo',
                'line2' => 'Building B, Floor 4 — Vendor HQ',
                'postal_code' => '11835',
                'phone' => '+201001120001',
            ],
            [
                'city' => 'Cairo',
                'type' => VendorAddressType::LEGAL->value,
                'line1' => '44 Abbas El Akkad Street, Nasr City, Cairo',
                'line2' => 'Legal registration office',
                'postal_code' => '11765',
                'phone' => '+201001120002',
            ],
            [
                'city' => 'Cairo',
                'type' => VendorAddressType::WAREHOUSE->value,
                'line1' => 'Industrial Zone Plot 18, Obour City, Cairo',
                'line2' => 'Main fulfillment warehouse',
                'postal_code' => '11828',
                'phone' => '+201001120003',
            ],
            [
                'city' => 'Cairo',
                'type' => VendorAddressType::RETURNS->value,
                'line1' => '9 Road 9, Maadi Digla, Cairo',
                'line2' => 'Customer returns desk',
                'postal_code' => '11431',
                'phone' => '+201001120004',
            ],
            [
                'city' => 'Giza',
                'type' => VendorAddressType::OFFICE->value,
                'line1' => '19 Tahrir Street, Dokki, Giza',
                'line2' => 'Commercial operations office',
                'postal_code' => '12311',
                'phone' => '+201001120005',
            ],
            [
                'city' => 'Giza',
                'type' => VendorAddressType::WAREHOUSE->value,
                'line1' => 'Industrial Zone A2, 6th of October City, Giza',
                'line2' => 'Regional distribution center',
                'postal_code' => '12588',
                'phone' => '+201001120006',
            ],
            [
                'city' => 'Giza',
                'type' => VendorAddressType::OFFICE->value,
                'line1' => '26 Gameat El Dowal El Arabeya, Mohandessin, Giza',
                'line2' => 'Sales & partner desk',
                'postal_code' => '12411',
                'phone' => '+201001120007',
            ],
            [
                'city' => 'Alexandria',
                'type' => VendorAddressType::OFFICE->value,
                'line1' => '7 Victor Emanuel Square, Smouha, Alexandria',
                'line2' => 'Coastal region office',
                'postal_code' => '21648',
                'phone' => '+201001120008',
            ],
            [
                'city' => 'Alexandria',
                'type' => VendorAddressType::WAREHOUSE->value,
                'line1' => 'Industrial Zone 3, New Borg El Arab, Alexandria',
                'line2' => 'Alexandria outbound warehouse',
                'postal_code' => '21934',
                'phone' => '+201001120009',
            ],
            [
                'city' => 'Mansoura',
                'type' => VendorAddressType::OFFICE->value,
                'line1' => '15 Gomhoria Street, Toriel, Mansoura',
                'line2' => 'Delta sales office',
                'postal_code' => '35511',
                'phone' => '+201001120010',
            ],
            [
                'city' => 'Tanta',
                'type' => VendorAddressType::LEGAL->value,
                'line1' => '8 El Geish Street, Tanta, Gharbia',
                'line2' => 'Registered commercial address',
                'postal_code' => '31511',
                'phone' => '+201001120011',
            ],
            [
                'city' => 'Port Said',
                'type' => VendorAddressType::WAREHOUSE->value,
                'line1' => '11 Mohamed Ali Street, Port Said',
                'line2' => 'Canal zone logistics hub',
                'postal_code' => '42511',
                'phone' => '+201001120012',
            ],
            [
                'city' => 'Luxor',
                'type' => VendorAddressType::OFFICE->value,
                'line1' => '4 Karnak Temple Road, Luxor',
                'line2' => 'Upper Egypt liaison office',
                'postal_code' => '85951',
                'phone' => '+201001120013',
            ],
            [
                'city' => 'Aswan',
                'type' => VendorAddressType::RETURNS->value,
                'line1' => '3 Corniche El Nile, Aswan',
                'line2' => 'Southern returns collection point',
                'postal_code' => '81511',
                'phone' => '+201001120014',
            ],
            [
                'city' => 'Cairo',
                'type' => VendorAddressType::OFFICE->value,
                'line1' => '18 Baghdad Street, Korba, Heliopolis, Cairo',
                'line2' => 'Heliopolis branch office',
                'postal_code' => '11757',
                'phone' => '+201001120015',
            ],
            [
                'city' => 'Giza',
                'type' => VendorAddressType::OFFICE->value,
                'line1' => 'Arcade 2, Hyper One Road, Sheikh Zayed, Giza',
                'line2' => 'West Cairo commercial suite',
                'postal_code' => '12588',
                'phone' => '+201001120016',
            ],
        ];
    }

    /**
     * @return array{country_id: ?int, state_id: ?int, city_id: ?int, cities: array<string, array{city_id: int, state_id: int}>}
     */
    private function resolveEgyptGeo(): array
    {
        $empty = ['country_id' => null, 'state_id' => null, 'city_id' => null, 'cities' => []];

        if (! class_exists(Country::class)) {
            return $empty;
        }

        $country = Country::query()->where('code', 'EG')->first();
        if (! $country) {
            return $empty;
        }

        $cities = [];
        $wanted = [
            'Cairo', 'Giza', 'Alexandria', 'Mansoura', 'Tanta', 'Zagazig',
            'Ismailia', 'Port Said', 'Suez', 'Asyut', 'Luxor', 'Aswan',
            'Hurghada', 'Sharm El Sheikh', 'Damietta', 'Beni Suef',
        ];

        foreach ($wanted as $name) {
            $city = City::query()
                ->whereTranslation('name', $name, 'en')
                ->whereHas('state', fn ($q) => $q->where('country_id', $country->id))
                ->first();

            if ($city) {
                $cities[$name] = [
                    'city_id' => (int) $city->id,
                    'state_id' => (int) $city->state_id,
                ];
            }
        }

        $fallbackCity = $cities['Cairo'] ?? (reset($cities) ?: null);

        return [
            'country_id' => (int) $country->id,
            'state_id' => $fallbackCity['state_id'] ?? State::query()->where('country_id', $country->id)->value('id'),
            'city_id' => $fallbackCity['city_id'] ?? null,
            'cities' => $cities,
        ];
    }
}
