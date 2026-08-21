<?php

namespace Modules\Tenant\Database\Seeders;

use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;
use Modules\Core\App\Models\WorkingHour;
use Modules\Core\App\Models\WorkingHourSlot;
use Modules\Tenant\App\Enums\TenantTypeEnum;
use Modules\Tenant\App\Models\Tenant;

class TenantSeeder extends Seeder
{
    use ReportsSeederStatistics;

    public function run()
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

    private function createWorkingHours($workable)
    {
        $weeklySchedule = [
            1 => true,
            2 => true,
            3 => true,
            4 => true,
            5 => true,
            6 => false,
            7 => true,
        ];

        foreach ($weeklySchedule as $day => $isOpen) {
            $workingHour = WorkingHour::updateOrCreate(
                [
                    'workable_type' => get_class($workable),
                    'workable_id' => $workable->id,
                    'day' => $day,
                ],
                [
                    'is_open' => $isOpen,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );

            if ($isOpen) {
                $startTime = $day == 7 ? '10:00:00' : '09:00:00';
                $endTime = $day == 7 ? '14:00:00' : '17:00:00';

                WorkingHourSlot::create([
                    'working_hour_id' => $workingHour->id,
                    'start_time' => $startTime,
                    'end_time' => $endTime,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }
}
