<?php

declare(strict_types=1);

namespace Modules\Tenant\Database\Seeders;

use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;
use Modules\Area\App\Models\City;
use Modules\Area\App\Models\Country;
use Modules\Area\App\Models\State;
use Modules\Tenant\App\Enums\BranchAddressType;
use Modules\Tenant\App\Models\BranchAddress;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantBranch;

/**
 * Seeds 20 realistic Egyptian tenant branches (with 1:1 addresses).
 *
 * Static fixture data — no factories. Idempotent by (tenant, English name).
 * Requires TenantSeeder (and Area country/state/city seeders for geo FKs).
 */
class TenantBranchSeeder extends Seeder
{
    use ReportsSeederStatistics;

    public function run(): void
    {
        $created = 0;
        $updated = 0;
        $skippedTenants = [];
        $egypt = $this->resolveEgyptGeo();

        foreach ($this->branchDefinitions() as $tenantCode => $branches) {
            $tenant = Tenant::where('code', $tenantCode)->first();

            if (! $tenant) {
                $skippedTenants[] = $tenantCode;

                continue;
            }

            foreach ($branches as $branchData) {
                $existing = $this->findByEnglishName($tenant->id, $branchData['name:en']);

                if ($existing) {
                    $this->fillBranch($existing, $tenant->id, $branchData, $egypt);
                    $updated++;
                } else {
                    $this->fillBranch(new TenantBranch, $tenant->id, $branchData, $egypt);
                    $created++;
                }
            }
        }

        $this->seedStatistics('TenantBranchSeeder', [
            'Branches created' => $created,
            'Branches updated' => $updated,
            'Tenants missing (skipped)' => count($skippedTenants) === 0
                ? 'none'
                : implode(', ', $skippedTenants),
            'Tenant branches in database' => TenantBranch::count(),
            'Branch addresses in database' => BranchAddress::count(),
            'Egypt geo resolved' => $egypt['country_id'] ? 'yes' : 'no (Area seeders missing?)',
        ]);
    }

    private function findByEnglishName(int $tenantId, string $name): ?TenantBranch
    {
        return TenantBranch::where('tenant_id', $tenantId)
            ->whereTranslation('name', $name, 'en')
            ->first();
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array{country_id: ?int, state_id: ?int, city_id: ?int, cities: array<string, array{city_id: int, state_id: int}>}  $egypt
     */
    private function fillBranch(TenantBranch $branch, int $tenantId, array $data, array $egypt): void
    {
        $branch->fill([
            'tenant_id' => $tenantId,
            'phone' => $data['phone'],
            'email' => $data['email'],
        ]);

        $branch->translateOrNew('en')->name = $data['name:en'];
        $branch->translateOrNew('ar')->name = $data['name:ar'];
        $branch->save();

        $geo = $egypt['cities'][$data['city']] ?? [
            'city_id' => $egypt['city_id'],
            'state_id' => $egypt['state_id'],
        ];

        $branch->address()->updateOrCreate(
            ['branch_id' => $branch->id],
            [
                'tenant_id' => $tenantId,
                'type' => $data['type'] ?? BranchAddressType::STORE,
                'phone' => $data['address_phone'] ?? $data['phone'],
                'latitude' => $data['latitude'],
                'longitude' => $data['longitude'],
                'postal_code' => $data['postal_code'] ?? null,
                'country_id' => $egypt['country_id'],
                'state_id' => $geo['state_id'],
                'city_id' => $geo['city_id'],
                'en' => ['address' => $data['address:en'], 'label' => $data['label:en']],
                'ar' => ['address' => $data['address:ar'], 'label' => $data['label:ar']],
            ]
        );
    }

    /**
     * Resolve Egypt + a small city index by English name (best-effort).
     *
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

    /**
     * 20 static Egyptian branches across the three seeded tenants.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function branchDefinitions(): array
    {
        return [
            'TEN001' => [
                [
                    'name:en' => 'Northstar New Cairo Flagship',
                    'name:ar' => 'الفرع الرئيسي نورث ستار القاهرة الجديدة',
                    'city' => 'Cairo',
                    'address:en' => '12 Teseen Street, Fifth Settlement, New Cairo',
                    'address:ar' => '١٢ شارع التسعين، التجمع الخامس، القاهرة الجديدة',
                    'label:en' => 'Flagship Store',
                    'label:ar' => 'المتجر الرئيسي',
                    'type' => BranchAddressType::STORE,
                    'latitude' => 30.0131000,
                    'longitude' => 31.4913000,
                    'postal_code' => '11835',
                    'phone' => '+201001110101',
                    'email' => 'newcairo@northstar-seed.test',
                ],
                [
                    'name:en' => 'Northstar Nasr City Pickup',
                    'name:ar' => 'نقطة استلام نورث ستار مدينة نصر',
                    'city' => 'Cairo',
                    'address:en' => '44 Abbas El Akkad Street, Nasr City, Cairo',
                    'address:ar' => '٤٤ شارع عباس العقاد، مدينة نصر، القاهرة',
                    'label:en' => 'Pickup Point',
                    'label:ar' => 'نقطة الاستلام',
                    'type' => BranchAddressType::STORE,
                    'latitude' => 30.0596000,
                    'longitude' => 31.3441000,
                    'postal_code' => '11765',
                    'phone' => '+201001110102',
                    'email' => 'nasrcity@northstar-seed.test',
                ],
                [
                    'name:en' => 'Northstar Heliopolis Boutique',
                    'name:ar' => 'بوتيك نورث ستار مصر الجديدة',
                    'city' => 'Cairo',
                    'address:en' => '18 Baghdad Street, Korba, Heliopolis, Cairo',
                    'address:ar' => '١٨ شارع بغداد، الكوربة، مصر الجديدة، القاهرة',
                    'label:en' => 'Boutique',
                    'label:ar' => 'البوتيك',
                    'type' => BranchAddressType::STORE,
                    'latitude' => 30.0872000,
                    'longitude' => 31.3240000,
                    'postal_code' => '11757',
                    'phone' => '+201001110103',
                    'email' => 'heliopolis@northstar-seed.test',
                ],
                [
                    'name:en' => 'Northstar Maadi Showroom',
                    'name:ar' => 'صالة عرض نورث ستار المعادي',
                    'city' => 'Cairo',
                    'address:en' => '9 Road 9, Maadi Digla, Cairo',
                    'address:ar' => '٩ شارع ٩، المعادي دجلة، القاهرة',
                    'label:en' => 'Showroom',
                    'label:ar' => 'صالة العرض',
                    'type' => BranchAddressType::STORE,
                    'latitude' => 29.9602000,
                    'longitude' => 31.2769000,
                    'postal_code' => '11431',
                    'phone' => '+201001110104',
                    'email' => 'maadi@northstar-seed.test',
                ],
                [
                    'name:en' => 'Northstar Downtown Express Desk',
                    'name:ar' => 'مكتب نورث ستار وسط البلد السريع',
                    'city' => 'Cairo',
                    'address:en' => '5 Talaat Harb Street, Downtown, Cairo',
                    'address:ar' => '٥ شارع طلعت حرب، وسط البلد، القاهرة',
                    'label:en' => 'Express Desk',
                    'label:ar' => 'المكتب السريع',
                    'type' => BranchAddressType::OTHER,
                    'latitude' => 30.0470000,
                    'longitude' => 31.2380000,
                    'postal_code' => '11511',
                    'phone' => '+201001110105',
                    'email' => 'downtown@northstar-seed.test',
                ],
                [
                    'name:en' => 'Northstar 6th of October Warehouse',
                    'name:ar' => 'مستودع نورث ستار ٦ أكتوبر',
                    'city' => 'Giza',
                    'address:en' => 'Industrial Zone A2, 6th of October City, Giza',
                    'address:ar' => 'المنطقة الصناعية أ٢، مدينة ٦ أكتوبر، الجيزة',
                    'label:en' => 'Central Warehouse',
                    'label:ar' => 'المستودع المركزي',
                    'type' => BranchAddressType::WAREHOUSE,
                    'latitude' => 29.9285000,
                    'longitude' => 30.9185000,
                    'postal_code' => '12588',
                    'phone' => '+201001110106',
                    'email' => 'octwarehouse@northstar-seed.test',
                ],
                [
                    'name:en' => 'Northstar Sheikh Zayed Store',
                    'name:ar' => 'متجر نورث ستار الشيخ زايد',
                    'city' => 'Giza',
                    'address:en' => 'Arcade 2, Hyper One Road, Sheikh Zayed, Giza',
                    'address:ar' => 'آركيد ٢، طريق هايبر وان، الشيخ زايد، الجيزة',
                    'label:en' => 'Mall Store',
                    'label:ar' => 'متجر المول',
                    'type' => BranchAddressType::STORE,
                    'latitude' => 30.0248000,
                    'longitude' => 30.9746000,
                    'postal_code' => '12588',
                    'phone' => '+201001110107',
                    'email' => 'zayed@northstar-seed.test',
                ],
            ],
            'TEN002' => [
                [
                    'name:en' => 'Riverlane Smouha Office',
                    'name:ar' => 'مكتب ريفر لين سموحة',
                    'city' => 'Alexandria',
                    'address:en' => '7 Victor Emanuel Square, Smouha, Alexandria',
                    'address:ar' => '٧ ميدان فيكتور عمانويل، سموحة، الإسكندرية',
                    'label:en' => 'Regional Office',
                    'label:ar' => 'المكتب الإقليمي',
                    'type' => BranchAddressType::OFFICE,
                    'latitude' => 31.2156000,
                    'longitude' => 29.9553000,
                    'postal_code' => '21648',
                    'phone' => '+201002220201',
                    'email' => 'smouha@riverlane-seed.test',
                ],
                [
                    'name:en' => 'Riverlane Stanley Corniche Store',
                    'name:ar' => 'متجر ريفر لين كورنيش ستانلي',
                    'city' => 'Alexandria',
                    'address:en' => '22 Corniche El Nile, Stanley, Alexandria',
                    'address:ar' => '٢٢ كورنيش النيل، ستانلي، الإسكندرية',
                    'label:en' => 'Seaside Store',
                    'label:ar' => 'متجر الكورنيش',
                    'type' => BranchAddressType::STORE,
                    'latitude' => 31.2145000,
                    'longitude' => 29.9428000,
                    'postal_code' => '21532',
                    'phone' => '+201002220202',
                    'email' => 'stanley@riverlane-seed.test',
                ],
                [
                    'name:en' => 'Riverlane Borg El Arab Warehouse',
                    'name:ar' => 'مستودع ريفر لين برج العرب',
                    'city' => 'Alexandria',
                    'address:en' => 'Industrial Zone 3, New Borg El Arab, Alexandria',
                    'address:ar' => 'المنطقة الصناعية الثالثة، برج العرب الجديدة، الإسكندرية',
                    'label:en' => 'Warehouse',
                    'label:ar' => 'المستودع',
                    'type' => BranchAddressType::WAREHOUSE,
                    'latitude' => 30.9187000,
                    'longitude' => 29.5966000,
                    'postal_code' => '21934',
                    'phone' => null,
                    'email' => null,
                ],
                [
                    'name:en' => 'Riverlane Mansoura Branch',
                    'name:ar' => 'فرع ريفر لين المنصورة',
                    'city' => 'Mansoura',
                    'address:en' => '15 Gomhoria Street, Toriel, Mansoura',
                    'address:ar' => '١٥ شارع الجمهورية، توريل، المنصورة',
                    'label:en' => 'Delta Store',
                    'label:ar' => 'متجر الدلتا',
                    'type' => BranchAddressType::STORE,
                    'latitude' => 31.0409000,
                    'longitude' => 31.3785000,
                    'postal_code' => '35511',
                    'phone' => '+201002220204',
                    'email' => 'mansoura@riverlane-seed.test',
                ],
                [
                    'name:en' => 'Riverlane Tanta Branch',
                    'name:ar' => 'فرع ريفر لين طنطا',
                    'city' => 'Tanta',
                    'address:en' => '8 El Geish Street, Tanta, Gharbia',
                    'address:ar' => '٨ شارع الجيش، طنطا، الغربية',
                    'label:en' => 'City Store',
                    'label:ar' => 'متجر المدينة',
                    'type' => BranchAddressType::STORE,
                    'latitude' => 30.7865000,
                    'longitude' => 31.0004000,
                    'postal_code' => '31511',
                    'phone' => '+201002220205',
                    'email' => 'tanta@riverlane-seed.test',
                ],
                [
                    'name:en' => 'Riverlane Port Said Logistics Hub',
                    'name:ar' => 'مركز لوجستي ريفر لين بورسعيد',
                    'city' => 'Port Said',
                    'address:en' => 'Free Zone Gate 2, Port Said',
                    'address:ar' => 'بوابة المنطقة الحرة ٢، بورسعيد',
                    'label:en' => 'Logistics Hub',
                    'label:ar' => 'المركز اللوجستي',
                    'type' => BranchAddressType::WAREHOUSE,
                    'latitude' => 31.2653000,
                    'longitude' => 32.3019000,
                    'postal_code' => '42511',
                    'phone' => '+201002220206',
                    'email' => 'portsaid@riverlane-seed.test',
                ],
                [
                    'name:en' => 'Riverlane Ismailia Store',
                    'name:ar' => 'متجر ريفر لين الإسماعيلية',
                    'city' => 'Ismailia',
                    'address:en' => '3 Shebin El Kom Street, Ismailia',
                    'address:ar' => '٣ شارع شبين الكوم، الإسماعيلية',
                    'label:en' => 'Canal Store',
                    'label:ar' => 'متجر القناة',
                    'type' => BranchAddressType::STORE,
                    'latitude' => 30.5965000,
                    'longitude' => 32.2715000,
                    'postal_code' => '41511',
                    'phone' => '+201002220207',
                    'email' => 'ismailia@riverlane-seed.test',
                ],
            ],
            'TEN003' => [
                [
                    'name:en' => 'Palm Basket Dokki Head Office',
                    'name:ar' => 'المقر الرئيسي بالم باسكت الدقي',
                    'city' => 'Giza',
                    'address:en' => '19 Tahrir Street, Dokki, Giza',
                    'address:ar' => '١٩ شارع التحرير، الدقي، الجيزة',
                    'label:en' => 'Head Office',
                    'label:ar' => 'المقر الرئيسي',
                    'type' => BranchAddressType::OFFICE,
                    'latitude' => 30.0384000,
                    'longitude' => 31.2123000,
                    'postal_code' => '12311',
                    'phone' => '+201003330301',
                    'email' => 'dokki@palmbasket-seed.test',
                ],
                [
                    'name:en' => 'Palm Basket Mohandessin Market',
                    'name:ar' => 'سوق بالم باسكت المهندسين',
                    'city' => 'Giza',
                    'address:en' => '26 Gameat El Dowal El Arabeya, Mohandessin, Giza',
                    'address:ar' => '٢٦ شارع جامعة الدول العربية، المهندسين، الجيزة',
                    'label:en' => 'Fresh Market',
                    'label:ar' => 'سوق الطازج',
                    'type' => BranchAddressType::STORE,
                    'latitude' => 30.0578000,
                    'longitude' => 31.2001000,
                    'postal_code' => '12411',
                    'phone' => '+201003330302',
                    'email' => 'mohandessin@palmbasket-seed.test',
                ],
                [
                    'name:en' => 'Palm Basket Haram Store',
                    'name:ar' => 'متجر بالم باسكت الهرم',
                    'city' => 'Giza',
                    'address:en' => '110 Haram Street, near Mariotia, Giza',
                    'address:ar' => '١١٠ شارع الهرم، بالقرب من المريوطية، الجيزة',
                    'label:en' => 'Neighborhood Store',
                    'label:ar' => 'متجر الحي',
                    'type' => BranchAddressType::STORE,
                    'latitude' => 29.9972000,
                    'longitude' => 31.1508000,
                    'postal_code' => '12556',
                    'phone' => '+201003330303',
                    'email' => 'haram@palmbasket-seed.test',
                ],
                [
                    'name:en' => 'Palm Basket Luxor Store',
                    'name:ar' => 'متجر بالم باسكت الأقصر',
                    'city' => 'Luxor',
                    'address:en' => '4 Karnak Temple Road, Luxor',
                    'address:ar' => '٤ طريق معبد الكرنك، الأقصر',
                    'label:en' => 'Upper Egypt Store',
                    'label:ar' => 'متجر الصعيد',
                    'type' => BranchAddressType::STORE,
                    'latitude' => 25.7188000,
                    'longitude' => 32.6573000,
                    'postal_code' => '85951',
                    'phone' => '+201003330304',
                    'email' => 'luxor@palmbasket-seed.test',
                ],
                [
                    'name:en' => 'Palm Basket Aswan Store',
                    'name:ar' => 'متجر بالم باسكت أسوان',
                    'city' => 'Aswan',
                    'address:en' => '11 Corniche El Nile, Aswan',
                    'address:ar' => '١١ كورنيش النيل، أسوان',
                    'label:en' => 'Nile Store',
                    'label:ar' => 'متجر النيل',
                    'type' => BranchAddressType::STORE,
                    'latitude' => 24.0889000,
                    'longitude' => 32.8998000,
                    'postal_code' => '81511',
                    'phone' => '+201003330305',
                    'email' => 'aswan@palmbasket-seed.test',
                ],
                [
                    'name:en' => 'Palm Basket Hurghada Resort Desk',
                    'name:ar' => 'مكتب بالم باسكت الغردقة للمنتزهات',
                    'city' => 'Hurghada',
                    'address:en' => 'Village Road, El Mamsha, Hurghada',
                    'address:ar' => 'طريق القرية، الممشى، الغردقة',
                    'label:en' => 'Resort Desk',
                    'label:ar' => 'مكتب المنتجع',
                    'type' => BranchAddressType::OTHER,
                    'latitude' => 27.2579000,
                    'longitude' => 33.8116000,
                    'postal_code' => '84511',
                    'phone' => '+201003330306',
                    'email' => 'hurghada@palmbasket-seed.test',
                ],
            ],
        ];
    }
}
