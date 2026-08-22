<?php

declare(strict_types=1);

namespace Modules\Tenant\Database\Seeders;

use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;
use Modules\Core\App\Contracts\WorkingHoursServiceInterface;
use Modules\Core\App\Enums\WeekDay;
use Modules\Tenant\App\Enums\TenantTypeEnum;
use Modules\Tenant\App\Models\Tenant;

class TenantSeeder extends Seeder
{
    use ReportsSeederStatistics;

    public function run(): void
    {
        $tenants = [
            [
                'code' => 'TEN001',
                'type' => TenantTypeEnum::RETAILER,
                'name:en' => 'Northstar Marketplace',
                'name:ar' => 'نورث ستار ماركت بليس',
                'slug:en' => 'northstar-marketplace',
                'slug:ar' => 'نورث-ستار-ماركت',
                'email' => 'admin@northstar-seed.test',
                'phone' => '+20 100 111 0001',
                'owners' => [
                    [
                        'name' => 'Omar El-Sayed',
                        'title' => 'Store Operations Manager',
                        'email' => 'operations@northstar-seed.test',
                        'phone' => '+20 100 111 0002',
                    ],
                ],
            ],
            [
                'code' => 'TEN002',
                'type' => TenantTypeEnum::RETAILER,
                'name:en' => 'Riverlane Retail',
                'name:ar' => 'ريفر لين ريتيل',
                'slug:en' => 'riverlane-retail',
                'slug:ar' => 'ريفر-لين-ريتيل',
                'email' => 'admin@riverlane-seed.test',
                'phone' => '+20 100 222 0001',
                'owners' => [
                    [
                        'name' => 'Nadine Hassan',
                        'title' => 'Catalog Manager',
                        'email' => 'catalog@riverlane-seed.test',
                        'phone' => '+20 100 222 0002',
                    ],
                ],
            ],
            [
                'code' => 'TEN003',
                'type' => TenantTypeEnum::RETAILER,
                'name:en' => 'Palm Basket',
                'name:ar' => 'بالم باسكت',
                'slug:en' => 'palm-basket',
                'slug:ar' => 'بالم-باسكت',
                'email' => 'admin@palmbasket-seed.test',
                'phone' => '+20 100 333 0001',
                'owners' => [
                    [
                        'name' => 'Karim Saleh',
                        'title' => 'Customer Success Manager',
                        'email' => 'success@palmbasket-seed.test',
                        'phone' => '+20 100 333 0002',
                    ],
                ],
            ],
        ];

        foreach ($tenants as $tenantData) {
            $tenant = Tenant::create([
                'code' => $tenantData['code'],
                'type' => $tenantData['type'],
                'email' => $tenantData['email'],
                'phone' => $tenantData['phone'],
                'image' => null,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $tenant->translateOrNew('en')->name = $tenantData['name:en'];
            $tenant->translateOrNew('en')->slug = $tenantData['slug:en'];
            $tenant->translateOrNew('ar')->name = $tenantData['name:ar'];
            $tenant->translateOrNew('ar')->slug = $tenantData['slug:ar'];
            $tenant->save();

            $this->createWorkingHours($tenant);

            // Branches and their addresses are seeded by TenantBranchSeeder,
            // which runs next. They were inlined here until the branch address
            // became translatable (2026-08-21) — keeping two places that build
            // the same rows meant one of them was always about to go stale.
        }

        $this->seedStatistics('TenantSeeder', [
            'Tenants in definition' => count($tenants),
            'Tenants in database' => Tenant::count(),
        ]);
    }

    /**
     * Seed a full week of working hours matching UpdateWorkingHoursRequest shape.
     * Sun–Thu + Sat open; Friday closed. Saturday uses shorter hours.
     */
    private function createWorkingHours(Tenant $tenant): void
    {
        $weekdaySlot = [['from' => '09:00', 'to' => '17:00']];
        $saturdaySlot = [['from' => '10:00', 'to' => '14:00']];

        $workingDays = [
            ['day' => WeekDay::Sunday->value, 'is_open' => 1, 'slots' => $weekdaySlot],
            ['day' => WeekDay::Monday->value, 'is_open' => 1, 'slots' => $weekdaySlot],
            ['day' => WeekDay::Tuesday->value, 'is_open' => 1, 'slots' => $weekdaySlot],
            ['day' => WeekDay::Wednesday->value, 'is_open' => 1, 'slots' => $weekdaySlot],
            ['day' => WeekDay::Thursday->value, 'is_open' => 1, 'slots' => $weekdaySlot],
            ['day' => WeekDay::Friday->value, 'is_open' => 0, 'slots' => []],
            ['day' => WeekDay::Saturday->value, 'is_open' => 1, 'slots' => $saturdaySlot],
        ];

        app(WorkingHoursServiceInterface::class)->createOrUpdate($tenant, $workingDays);
    }
}
