<?php

namespace Modules\Tenant\database\seeders;

use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;
use Modules\Core\App\Models\WorkingHour;
use Modules\Core\App\Models\WorkingHourSlot;
use Modules\Tenant\App\Enums\TenantTypeEnum;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantBranch;
use Modules\Tenant\App\Models\TenantOwner;

class TenantSeeder extends Seeder
{
    use ReportsSeederStatistics;

    public function run()
    {
        $tenants = [
            [
                'code' => 'TEN001',
                'type' => TenantTypeEnum::CORPORATE,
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
                'branches' => [
                    [
                        'name:en' => 'Northstar Cairo Storefront',
                        'name:ar' => 'واجهة نورث ستار القاهرة',
                        'address' => 'New Cairo, Cairo',
                        'latitude' => 30.0131,
                        'longitude' => 31.4913,
                        'phone' => '+20 100 111 0003',
                        'email' => 'cairo@northstar-seed.test',
                    ],
                ],
            ],
            [
                'code' => 'TEN002',
                'type' => TenantTypeEnum::CORPORATE,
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
                'branches' => [
                    [
                        'name:en' => 'Riverlane Alexandria Office',
                        'name:ar' => 'مكتب ريفر لين الإسكندرية',
                        'address' => 'Smouha, Alexandria',
                        'latitude' => 31.2156,
                        'longitude' => 29.9553,
                        'phone' => '+20 100 222 0003',
                        'email' => 'alex@riverlane-seed.test',
                    ],
                ],
            ],
            [
                'code' => 'TEN003',
                'type' => TenantTypeEnum::CORPORATE,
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
                'branches' => [
                    [
                        'name:en' => 'Palm Basket Giza Office',
                        'name:ar' => 'مكتب بالم باسكت الجيزة',
                        'address' => 'Dokki, Giza',
                        'latitude' => 30.0384,
                        'longitude' => 31.2123,
                        'phone' => '+20 100 333 0003',
                        'email' => 'giza@palmbasket-seed.test',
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

            foreach ($tenantData['owners'] as $ownerData) {
                TenantOwner::create([
                    'tenant_id' => $tenant->id,
                    'name' => $ownerData['name'],
                    'title' => $ownerData['title'],
                    'email' => $ownerData['email'],
                    'phone' => $ownerData['phone'],
                    'is_active' => true,
                    'image' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            foreach ($tenantData['branches'] as $branchData) {
                $branch = TenantBranch::create([
                    'tenant_id' => $tenant->id,
                    'address' => $branchData['address'],
                    'latitude' => $branchData['latitude'],
                    'longitude' => $branchData['longitude'],
                    'phone' => $branchData['phone'],
                    'email' => $branchData['email'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $branch->translateOrNew('en')->name = $branchData['name:en'];
                $branch->translateOrNew('ar')->name = $branchData['name:ar'];
                $branch->save();
            }
        }

        $this->seedStatistics('TenantSeeder', [
            'Tenants in definition' => count($tenants),
            'Owner records created' => collect($tenants)->sum(fn (array $tenant) => count($tenant['owners'])),
            'Branch records created' => collect($tenants)->sum(fn (array $tenant) => count($tenant['branches'])),
            'Tenants in database' => Tenant::count(),
            'Tenant branches in database' => TenantBranch::count(),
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
