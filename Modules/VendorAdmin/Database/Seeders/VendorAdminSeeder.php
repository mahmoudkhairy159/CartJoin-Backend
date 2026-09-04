<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\Database\Seeders;

use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Core\Database\Seeders\Data\EgyptEcommerceCorporates;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Area\App\Models\City;
use Modules\Area\App\Models\Country;
use Modules\Area\App\Models\State;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Enums\Gender;
use Modules\VendorAdmin\App\Enums\VendorAdminAddressType;
use Modules\VendorAdmin\App\Enums\VendorRolePermissionType;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorRole;

/**
 * Seeds vendor admins (legacy + Egypt e-commerce) with nested profile and
 * address payloads matching StoreVendorAdminRequest.
 */
class VendorAdminSeeder extends Seeder
{
    use ReportsSeederStatistics;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $vendorIds = DB::table('vendors')->pluck('id');

        if ($vendorIds->isEmpty()) {
            $this->command->warn('No vendors found. Please seed vendors before vendor admins.');
            $this->seedStatistics('VendorAdminSeeder', [
                'Status' => 'skipped — no vendors',
            ]);

            return;
        }

        $ownerRoleIdByVendor = VendorRole::withoutGlobalScopes()
            ->where('permission_type', VendorRolePermissionType::ALL->value)
            ->pluck('id', 'vendor_id');

        if ($ownerRoleIdByVendor->isEmpty()) {
            $this->command->warn('No vendor owner roles found. Please run VendorAdminRoleSeeder first.');
            $this->seedStatistics('VendorAdminSeeder', [
                'Status' => 'skipped — no vendor roles',
            ]);

            return;
        }

        $egypt = $this->resolveEgyptGeo();

        $admins = array_merge(
            $this->legacyAdmins($vendorIds->first(), $ownerRoleIdByVendor),
            $this->egyptEcommerceAdmins($ownerRoleIdByVendor)
        );

        $profilesSaved = 0;
        $addressesSaved = 0;

        foreach ($admins as $payload) {
            $profile = $payload['profile'] ?? [];
            $address = $payload['address'] ?? [];
            unset($payload['profile'], $payload['address']);

            $vendorAdmin = VendorAdmin::withoutGlobalScopes()->updateOrCreate(
                ['email' => $payload['email']],
                $payload
            );

            if ($profile !== []) {
                $vendorAdmin->profile()->updateOrCreate(
                    ['admin_id' => $vendorAdmin->id],
                    $profile
                );
                $profilesSaved++;
            }

            if ($address !== []) {
                $resolvedAddress = $this->resolveAddressGeo($address, $egypt);

                $vendorAdmin->address()->updateOrCreate(
                    ['admin_id' => $vendorAdmin->id],
                    array_merge(
                        ['vendor_id' => $vendorAdmin->vendor_id],
                        $resolvedAddress
                    )
                );
                $addressesSaved++;
            }
        }

        $this->seedStatistics('VendorAdminSeeder', [
            'Admins seeded' => count($admins),
            'Legacy admins' => 2,
            'Egypt e-commerce vendor admins' => 50,
            'Profiles saved' => $profilesSaved,
            'Addresses saved' => $addressesSaved,
            'Egypt geo resolved' => $egypt['country_id'] ? 'yes' : 'no (Area seeders missing?)',
            'Rows in vendor_admins' => VendorAdmin::withoutGlobalScopes()->count(),
        ]);
    }

    /**
     * @param  \Illuminate\Support\Collection<int|string, mixed>  $ownerRoleIdByVendor
     * @return list<array<string, mixed>>
     */
    private function legacyAdmins(mixed $firstVendorId, $ownerRoleIdByVendor): array
    {
        $roleId = $ownerRoleIdByVendor->get($firstVendorId);

        if ($roleId === null) {
            $this->command?->warn("Owner role missing for vendor {$firstVendorId}. Skipping legacy vendor admins.");

            return [];
        }

        return [
            [
                'vendor_id' => $firstVendorId,
                'role_id' => $roleId,
                'name' => 'Vendor Owner',
                'email' => 'vendor.owner@example.com',
                'password' => 'Vendor@12345',
                'is_active' => 1,
                'is_owner' => 1,
                'profile' => [
                    'preferred_locale' => 'ar',
                    'bio' => 'مالك حساب المورد الرئيسي لمنصة التجارة الإلكترونية في مصر.',
                    'preferences' => [
                        'notifications' => ['email' => true, 'sms' => true],
                        'theme' => 'light',
                        'timezone' => 'Africa/Cairo',
                    ],
                    'additional_information' => [
                        'whatsapp' => '+201012345001',
                        'secondary_email' => 'owner.ops@example.com',
                    ],
                    'date_of_birth' => '1985-03-15',
                    'gender' => Gender::MALE->value,
                    'nationality' => 'Egyptian',
                    'national_id' => '28503150101234',
                ],
                'address' => [
                    'type' => VendorAdminAddressType::OFFICE->value,
                    'label' => 'المكتب الرئيسي - مدينة نصر',
                    'phone' => '+201012345001',
                    'address' => '15 Abbas El Akkad Street, Nasr City, Cairo',
                    'latitude' => 30.0561000,
                    'longitude' => 31.3300000,
                    'city' => 'Cairo',
                    'postal_code' => '11765',
                ],
            ],
            [
                'vendor_id' => $firstVendorId,
                'role_id' => $roleId,
                'name' => 'Vendor Staff',
                'email' => 'vendor.staff@example.com',
                'password' => 'Vendor@12345',
                'is_active' => 1,
                'is_owner' => 0,
                'profile' => [
                    'preferred_locale' => 'ar',
                    'bio' => 'موظف عمليات المورد مسؤول عن الكتالوج والطلبات اليومية.',
                    'preferences' => [
                        'notifications' => ['email' => true, 'sms' => false],
                        'theme' => 'light',
                        'timezone' => 'Africa/Cairo',
                    ],
                    'additional_information' => [
                        'whatsapp' => '+201012345002',
                        'department' => 'Catalog Operations',
                    ],
                    'date_of_birth' => '1992-07-22',
                    'gender' => Gender::FEMALE->value,
                    'nationality' => 'Egyptian',
                    'national_id' => '29207220104567',
                ],
                'address' => [
                    'type' => VendorAdminAddressType::WORK->value,
                    'label' => 'مكتب العمل - المهندسين',
                    'phone' => '+201012345002',
                    'address' => '26 Gameat El Dowal El Arabeya, Mohandessin, Giza',
                    'latitude' => 30.0578000,
                    'longitude' => 31.2001000,
                    'city' => 'Giza',
                    'postal_code' => '12411',
                ],
            ],
        ];
    }

    /**
     * @param  \Illuminate\Support\Collection<int|string, mixed>  $ownerRoleIdByVendor
     * @return list<array<string, mixed>>
     */
    private function egyptEcommerceAdmins($ownerRoleIdByVendor): array
    {
        $admins = [];
        $vendorsByEmail = Vendor::withoutGlobalScopes()
            ->get(['id', 'email'])
            ->keyBy('email');

        $locations = $this->egyptianLocations();

        foreach (EgyptEcommerceCorporates::all() as $i => $corp) {
            $vendorEmail = 'vendor@'.$corp['domain'];
            $vendor = $vendorsByEmail->get($vendorEmail);

            if ($vendor === null) {
                $this->command?->warn("Vendor missing for {$vendorEmail}. Skipping vendor admin.");

                continue;
            }

            $roleId = $ownerRoleIdByVendor->get($vendor->id);

            if ($roleId === null) {
                $this->command?->warn("Owner role missing for vendor {$vendor->id}. Skipping vendor admin.");

                continue;
            }

            $location = $locations[$i % count($locations)];
            $gender = $i % 3 === 0 ? Gender::FEMALE : Gender::MALE;
            $birthYear = 1978 + ($i % 20);
            $birthMonth = str_pad((string) (($i % 12) + 1), 2, '0', STR_PAD_LEFT);
            $birthDay = str_pad((string) (($i % 27) + 1), 2, '0', STR_PAD_LEFT);
            $phone = EgyptEcommerceCorporates::seedPhone($i + 4, 61);

            // Egyptian national ID century digit: 2 = 1900s, 3 = 2000s (seed-only, not real IDs)
            $century = $birthYear >= 2000 ? 3 : 2;
            $nationalId = sprintf(
                '%d%02d%s01%05d',
                $century,
                $birthYear % 100,
                $birthMonth.$birthDay,
                20000 + $i
            );

            $admins[] = [
                'vendor_id' => $vendor->id,
                'role_id' => $roleId,
                'name' => $corp['owner_name'],
                'email' => 'va.'.Str::slug($corp['slug'], '.').'@'.$corp['domain'],
                'password' => 'Vendor@12345',
                'is_active' => 1,
                'is_owner' => 1,
                'profile' => [
                    'preferred_locale' => $i % 4 === 0 ? 'en' : 'ar',
                    'bio' => sprintf(
                        'Vendor owner for %s (%s). Manages marketplace operations across Greater Cairo and regional fulfillment.',
                        $corp['name_en'],
                        $corp['name_ar']
                    ),
                    'preferences' => [
                        'notifications' => [
                            'email' => true,
                            'sms' => $i % 2 === 0,
                            'push' => true,
                        ],
                        'theme' => $i % 5 === 0 ? 'dark' : 'light',
                        'timezone' => 'Africa/Cairo',
                        'currency_display' => 'EGP',
                    ],
                    'additional_information' => [
                        'whatsapp' => $phone,
                        'company' => $corp['name_en'],
                        'title' => $corp['owner_title'],
                        'governorate' => $location['governorate'],
                    ],
                    'date_of_birth' => "{$birthYear}-{$birthMonth}-{$birthDay}",
                    'gender' => $gender->value,
                    'nationality' => 'Egyptian',
                    'national_id' => $nationalId,
                ],
                'address' => [
                    'type' => $location['type'],
                    'label' => $location['label'],
                    'phone' => $phone,
                    'address' => $location['address'],
                    'latitude' => $location['latitude'],
                    'longitude' => $location['longitude'],
                    'city' => $location['city'],
                    'postal_code' => $location['postal_code'],
                ],
            ];
        }

        return $admins;
    }

    /**
     * Realistic Egyptian office / work addresses used cyclically for seeded admins.
     *
     * @return list<array{
     *     city: string,
     *     governorate: string,
     *     label: string,
     *     address: string,
     *     latitude: float,
     *     longitude: float,
     *     postal_code: string,
     *     type: int
     * }>
     */
    private function egyptianLocations(): array
    {
        return [
            [
                'city' => 'Cairo',
                'governorate' => 'Cairo',
                'label' => 'مكتب التجمع الخامس',
                'address' => '12 Teseen Street, Fifth Settlement, New Cairo',
                'latitude' => 30.0131000,
                'longitude' => 31.4913000,
                'postal_code' => '11835',
                'type' => VendorAdminAddressType::OFFICE->value,
            ],
            [
                'city' => 'Cairo',
                'governorate' => 'Cairo',
                'label' => 'مكتب مدينة نصر',
                'address' => '44 Abbas El Akkad Street, Nasr City, Cairo',
                'latitude' => 30.0596000,
                'longitude' => 31.3441000,
                'postal_code' => '11765',
                'type' => VendorAdminAddressType::WORK->value,
            ],
            [
                'city' => 'Cairo',
                'governorate' => 'Cairo',
                'label' => 'مكتب مصر الجديدة',
                'address' => '18 Baghdad Street, Korba, Heliopolis, Cairo',
                'latitude' => 30.0872000,
                'longitude' => 31.3240000,
                'postal_code' => '11757',
                'type' => VendorAdminAddressType::OFFICE->value,
            ],
            [
                'city' => 'Cairo',
                'governorate' => 'Cairo',
                'label' => 'مكتب المعادي',
                'address' => '9 Road 9, Maadi Digla, Cairo',
                'latitude' => 29.9602000,
                'longitude' => 31.2769000,
                'postal_code' => '11431',
                'type' => VendorAdminAddressType::HOME->value,
            ],
            [
                'city' => 'Cairo',
                'governorate' => 'Cairo',
                'label' => 'مكتب وسط البلد',
                'address' => '5 Talaat Harb Street, Downtown, Cairo',
                'latitude' => 30.0470000,
                'longitude' => 31.2380000,
                'postal_code' => '11511',
                'type' => VendorAdminAddressType::WORK->value,
            ],
            [
                'city' => 'Giza',
                'governorate' => 'Giza',
                'label' => 'مكتب الدقي',
                'address' => '19 Tahrir Street, Dokki, Giza',
                'latitude' => 30.0384000,
                'longitude' => 31.2123000,
                'postal_code' => '12311',
                'type' => VendorAdminAddressType::OFFICE->value,
            ],
            [
                'city' => 'Giza',
                'governorate' => 'Giza',
                'label' => 'مكتب المهندسين',
                'address' => '26 Gameat El Dowal El Arabeya, Mohandessin, Giza',
                'latitude' => 30.0578000,
                'longitude' => 31.2001000,
                'postal_code' => '12411',
                'type' => VendorAdminAddressType::WORK->value,
            ],
            [
                'city' => 'Giza',
                'governorate' => 'Giza',
                'label' => 'مكتب الشيخ زايد',
                'address' => 'Arcade 2, Hyper One Road, Sheikh Zayed, Giza',
                'latitude' => 30.0248000,
                'longitude' => 30.9746000,
                'postal_code' => '12588',
                'type' => VendorAdminAddressType::OFFICE->value,
            ],
            [
                'city' => 'Giza',
                'governorate' => 'Giza',
                'label' => 'مستودع ٦ أكتوبر',
                'address' => 'Industrial Zone A2, 6th of October City, Giza',
                'latitude' => 29.9285000,
                'longitude' => 30.9185000,
                'postal_code' => '12588',
                'type' => VendorAdminAddressType::OTHER->value,
            ],
            [
                'city' => 'Alexandria',
                'governorate' => 'Alexandria',
                'label' => 'مكتب سموحة',
                'address' => '7 Victor Emanuel Square, Smouha, Alexandria',
                'latitude' => 31.2156000,
                'longitude' => 29.9553000,
                'postal_code' => '21648',
                'type' => VendorAdminAddressType::OFFICE->value,
            ],
            [
                'city' => 'Alexandria',
                'governorate' => 'Alexandria',
                'label' => 'مكتب ستانلي',
                'address' => '22 Corniche El Nile, Stanley, Alexandria',
                'latitude' => 31.2145000,
                'longitude' => 29.9428000,
                'postal_code' => '21532',
                'type' => VendorAdminAddressType::WORK->value,
            ],
            [
                'city' => 'Mansoura',
                'governorate' => 'Dakahlia',
                'label' => 'فرع المنصورة',
                'address' => '15 Gomhoria Street, Toriel, Mansoura',
                'latitude' => 31.0409000,
                'longitude' => 31.3785000,
                'postal_code' => '35511',
                'type' => VendorAdminAddressType::WORK->value,
            ],
            [
                'city' => 'Tanta',
                'governorate' => 'Gharbia',
                'label' => 'فرع طنطا',
                'address' => '8 El Geish Street, Tanta, Gharbia',
                'latitude' => 30.7865000,
                'longitude' => 31.0004000,
                'postal_code' => '31511',
                'type' => VendorAdminAddressType::OFFICE->value,
            ],
            [
                'city' => 'Luxor',
                'governorate' => 'Luxor',
                'label' => 'مكتب الأقصر',
                'address' => '4 Karnak Temple Road, Luxor',
                'latitude' => 25.7188000,
                'longitude' => 32.6573000,
                'postal_code' => '85951',
                'type' => VendorAdminAddressType::WORK->value,
            ],
            [
                'city' => 'Aswan',
                'governorate' => 'Aswan',
                'label' => 'مكتب أسوان',
                'address' => '3 Corniche El Nile, Aswan',
                'latitude' => 24.0889000,
                'longitude' => 32.8998000,
                'postal_code' => '81511',
                'type' => VendorAdminAddressType::OFFICE->value,
            ],
            [
                'city' => 'Port Said',
                'governorate' => 'Port Said',
                'label' => 'مكتب بورسعيد',
                'address' => '11 Mohamed Ali Street, Port Said',
                'latitude' => 31.2653000,
                'longitude' => 32.3019000,
                'postal_code' => '42511',
                'type' => VendorAdminAddressType::WORK->value,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $address
     * @param  array{country_id: ?int, state_id: ?int, city_id: ?int, cities: array<string, array{city_id: int, state_id: int}>}  $egypt
     * @return array<string, mixed>
     */
    private function resolveAddressGeo(array $address, array $egypt): array
    {
        $cityName = $address['city'] ?? null;
        unset($address['city']);

        $cityMeta = is_string($cityName) && isset($egypt['cities'][$cityName])
            ? $egypt['cities'][$cityName]
            : null;

        $address['country_id'] = $egypt['country_id'];
        $address['state_id'] = $cityMeta['state_id'] ?? $egypt['state_id'];
        $address['city_id'] = $cityMeta['city_id'] ?? $egypt['city_id'];

        return $address;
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
