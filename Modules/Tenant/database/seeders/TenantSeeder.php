<?php

namespace Modules\Tenant\database\seeders;

use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;

use Modules\Core\App\Models\WorkingHour;
use Modules\Core\App\Models\WorkingHourSlot;
use Modules\Tenant\App\Enums\TenantTypeEnum;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantOwner;
use Modules\Tenant\App\Models\TenantBranch;

class TenantSeeder extends Seeder
{
    use ReportsSeederStatistics;

    public function run()
    {
        $tenants = [
            [
                'code' => 'TEN001',
                'type' => TenantTypeEnum::CORPORATE,
                'name:en' => 'PepsiCo Egypt',
                'name:ar' => 'بيبسيكو مصر',
                'slug:en' => 'pepsico-egypt',
                'slug:ar' => 'بيبسيكو-مصر',
                'email' => 'transport@pepsico-seed.eg',
                'phone' => '+20 2 3829 4000',
                'image' => null,
                'owners' => [
                    [
                        'name' => 'عمر الشناوي',
                        'title' => 'مدير اللوجستيات',
                        'email' => 'logistics@pepsico-seed.eg',
                        'phone' => '+20 100 111 0001',
                    ],
                    [
                        'name' => 'نادين فهمي',
                        'title' => 'مدير الموارد البشرية',
                        'email' => 'hr@pepsico-seed.eg',
                        'phone' => '+20 100 111 0002',
                    ],
                ],
                'branches' => [
                    [
                        'name:en' => 'PepsiCo — 6th October Plant',
                        'name:ar' => 'بيبسيكو — مصنع السادس من أكتوبر',
                        'address' => 'المنطقة الصناعية أ، السادس من أكتوبر، الجيزة',
                        'latitude' => 29.9366,
                        'longitude' => 30.9168,
                        'phone' => '+20 2 3829 4001',
                        'email' => 'october.plant@pepsico-seed.eg',
                    ],
                    [
                        'name:en' => 'PepsiCo — Obour Distribution',
                        'name:ar' => 'بيبسيكو — توزيع العبور',
                        'address' => 'مدينة العبور، القليوبية',
                        'latitude' => 30.2289,
                        'longitude' => 31.4792,
                        'phone' => '+20 2 3829 4002',
                        'email' => 'obour@pepsico-seed.eg',
                    ],
                    [
                        'name:en' => 'PepsiCo — Nasr City HQ',
                        'name:ar' => 'بيبسيكو — مقر مدينة نصر',
                        'address' => 'منطقة أعمال مدينة نصر، القاهرة',
                        'latitude' => 30.0626,
                        'longitude' => 31.2497,
                        'phone' => '+20 2 3829 4003',
                        'email' => 'hq@pepsico-seed.eg',
                    ],
                ],
            ],
            [
                'code' => 'TEN002',
                'type' => TenantTypeEnum::CORPORATE,
                'name:en' => 'Chipsy Egypt',
                'name:ar' => 'شيبسي مصر',
                'slug:en' => 'chipsy-egypt',
                'slug:ar' => 'شيبسي-مصر',
                'email' => 'transport@chipsy-seed.eg',
                'phone' => '+20 2 3839 4000',
                'image' => null,
                'owners' => [
                    [
                        'name' => 'كريم منير',
                        'title' => 'مدير النقل',
                        'email' => 'fleet@chipsy-seed.eg',
                        'phone' => '+20 100 222 0001',
                    ],
                ],
                'branches' => [
                    [
                        'name:en' => 'Chipsy — 6th October Snacks Plant',
                        'name:ar' => 'شيبسي — مصنع السادس من أكتوبر',
                        'address' => 'المنطقة الصناعية، السادس من أكتوبر، الجيزة',
                        'latitude' => 29.9420,
                        'longitude' => 30.9100,
                        'phone' => '+20 2 3829 4101',
                        'email' => 'plant@chipsy-seed.eg',
                    ],
                    [
                        'name:en' => 'Chipsy — Obour Warehouse',
                        'name:ar' => 'شيبسي — مخازن العبور',
                        'address' => 'جنوب مدينة العبور، القليوبية',
                        'latitude' => 30.2150,
                        'longitude' => 31.4600,
                        'phone' => '+20 2 3829 4102',
                        'email' => 'warehouse@chipsy-seed.eg',
                    ],
                    [
                        'name:en' => 'Chipsy — Cairo Sales Office',
                        'name:ar' => 'شيبسي — مكتب مبيعات القاهرة',
                        'address' => 'وسط البلد، القاهرة',
                        'latitude' => 30.0444,
                        'longitude' => 31.2357,
                        'phone' => '+20 2 3829 4103',
                        'email' => 'cairo.sales@chipsy-seed.eg',
                    ],
                ],
            ],
            [
                'code' => 'TEN003',
                'type' => TenantTypeEnum::CORPORATE,
                'name:en' => 'Unilever Egypt',
                'name:ar' => 'يونيليفر مصر',
                'slug:en' => 'unilever-egypt',
                'slug:ar' => 'يونيليفر-مصر',
                'email' => 'fleet@unilever-seed.eg',
                'phone' => '+20 2 2401 3000',
                'image' => null,
                'owners' => [
                    [
                        'name' => 'ليلى رشاد',
                        'title' => 'مديرة سلسلة التوريد',
                        'email' => 'supply.chain@unilever-seed.eg',
                        'phone' => '+20 100 333 0001',
                    ],
                    [
                        'name' => 'ياسر حمزة',
                        'title' => 'مدير الصحة والسلامة',
                        'email' => 'hse@unilever-seed.eg',
                        'phone' => '+20 100 333 0002',
                    ],
                ],
                'branches' => [
                    [
                        'name:en' => 'Unilever — 6th October Factory',
                        'name:ar' => 'يونيليفر — مصنع أكتوبر',
                        'address' => 'المنطقة الصناعية، السادس من أكتوبر',
                        'latitude' => 29.9500,
                        'longitude' => 30.9050,
                        'phone' => '+20 2 2401 3001',
                        'email' => 'october@unilever-seed.eg',
                    ],
                    [
                        'name:en' => 'Unilever — Borg El Arab Plant',
                        'name:ar' => 'يونيليفر — مصنع برج العرب',
                        'address' => 'المنطقة الصناعية برج العرب، الإسكندرية',
                        'latitude' => 30.8465,
                        'longitude' => 29.6149,
                        'phone' => '+20 3 444 0000',
                        'email' => 'borg@unilever-seed.eg',
                    ],
                    [
                        'name:en' => 'Unilever — Mohandessin HQ',
                        'name:ar' => 'يونيليفر — مقر المهندسين',
                        'address' => 'المهندسين، الجيزة',
                        'latitude' => 30.0598,
                        'longitude' => 31.2016,
                        'phone' => '+20 2 2401 3003',
                        'email' => 'hq@unilever-seed.eg',
                    ],
                ],
            ],
            [
                'code' => 'TEN004',
                'type' => TenantTypeEnum::CORPORATE,
                'name:en' => 'Juhayna Food Industries',
                'name:ar' => 'جهينة للصناعات الغذائية',
                'slug:en' => 'juhayna-food-industries',
                'slug:ar' => 'جهينة-للصناعات-الغذائية',
                'email' => 'logistics@juhayna-seed.eg',
                'phone' => '+20 2 3827 0000',
                'image' => null,
                'owners' => [
                    [
                        'name' => 'هشام عادل',
                        'title' => 'مدير اللوجستيات',
                        'email' => 'transport@juhayna-seed.eg',
                        'phone' => '+20 100 444 0001',
                    ],
                ],
                'branches' => [
                    [
                        'name:en' => 'Juhayna — 6th October Dairy',
                        'name:ar' => 'جهينة — أكتوبر ألبان',
                        'address' => 'السادس من أكتوبر، الجيزة',
                        'latitude' => 29.9330,
                        'longitude' => 30.9200,
                        'phone' => '+20 2 3827 0001',
                        'email' => 'october@juhayna-seed.eg',
                    ],
                    [
                        'name:en' => 'Juhayna — Obour Complex',
                        'name:ar' => 'جهينة — مجمع العبور',
                        'address' => 'مدينة العبور، القليوبية',
                        'latitude' => 30.2250,
                        'longitude' => 31.4700,
                        'phone' => '+20 2 3827 0002',
                        'email' => 'obour@juhayna-seed.eg',
                    ],
                    [
                        'name:en' => 'Juhayna — Giza Admin',
                        'name:ar' => 'جهينة — إدارة الجيزة',
                        'address' => 'شارع الهرم، الجيزة',
                        'latitude' => 29.9870,
                        'longitude' => 31.1900,
                        'phone' => '+20 2 3827 0003',
                        'email' => 'giza.admin@juhayna-seed.eg',
                    ],
                ],
            ],
            [
                'code' => 'TEN005',
                'type' => TenantTypeEnum::CORPORATE,
                'name:en' => 'Domty',
                'name:ar' => 'دومتي',
                'slug:en' => 'domty',
                'slug:ar' => 'دومتي',
                'email' => 'transport@domty-seed.eg',
                'phone' => '+20 2 3827 7777',
                'image' => null,
                'owners' => [
                    [
                        'name' => 'رانيا مجدي',
                        'title' => 'مديرة التشغيل',
                        'email' => 'operations@domty-seed.eg',
                        'phone' => '+20 100 555 0001',
                    ],
                ],
                'branches' => [
                    [
                        'name:en' => 'Domty — 6th October Production',
                        'name:ar' => 'دومتي — إنتاج أكتوبر',
                        'address' => 'المنطقة الصناعية، السادس من أكتوبر',
                        'latitude' => 29.9380,
                        'longitude' => 30.9180,
                        'phone' => '+20 2 3827 7771',
                        'email' => 'october@domty-seed.eg',
                    ],
                    [
                        'name:en' => 'Domty — Nasr City Commercial',
                        'name:ar' => 'دومتي — تجاري مدينة نصر',
                        'address' => 'مدينة نصر، القاهرة',
                        'latitude' => 30.0510,
                        'longitude' => 31.3400,
                        'phone' => '+20 2 3827 7772',
                        'email' => 'nasr@domty-seed.eg',
                    ],
                    [
                        'name:en' => 'Domty — New Cairo Office',
                        'name:ar' => 'دومتي — مكتب القاهرة الجديدة',
                        'address' => 'التجمع الخامس، القاهرة الجديدة',
                        'latitude' => 30.0131,
                        'longitude' => 31.4913,
                        'phone' => '+20 2 3827 7773',
                        'email' => 'newcairo@domty-seed.eg',
                    ],
                ],
            ],
            [
                'code' => 'TEN006',
                'type' => TenantTypeEnum::CORPORATE,
                'name:en' => 'Mentmena',
                'name:ar' => 'منتمنة',
                'slug:en' => 'mentmena',
                'slug:ar' => 'منتمنة',
                'email' => 'info@mentmena.eg',
                'phone' => '+20 2 2400 0000',
                'image' => null,
                'owners' => [
                    [
                        'name' => 'خالد إبراهيم',
                        'title' => 'مدير العمليات',
                        'email' => 'khaled.ibrahim@mentmena.eg',
                        'phone' => '+20 100 200 3000',
                    ],
                    [
                        'name' => 'ليلى محمود',
                        'title' => 'مدير الموارد البشرية',
                        'email' => 'layla.mahmoud@mentmena.eg',
                        'phone' => '+20 100 200 3001',
                    ],
                ],
                'branches' => [
                    [
                        'name:en' => 'Mentmena — Nasr City HQ',
                        'name:ar' => 'منتمنة — مقر مدينة نصر',
                        'address' => 'منطقة أعمال مدينة نصر، القاهرة',
                        'latitude' => 30.0626,
                        'longitude' => 31.2497,
                        'phone' => '+20 2 2400 0001',
                        'email' => 'nasr@mentmena.eg',
                    ],
                    [
                        'name:en' => 'Mentmena — New Cairo Office',
                        'name:ar' => 'منتمنة — مكتب القاهرة الجديدة',
                        'address' => 'التجمع الخامس، القاهرة الجديدة',
                        'latitude' => 30.0180,
                        'longitude' => 31.4850,
                        'phone' => '+20 2 2400 0002',
                        'email' => 'newcairo@mentmena.eg',
                    ],
                    [
                        'name:en' => 'Mentmena — 6th October Logistics',
                        'name:ar' => 'منتمنة — لوجستيات أكتوبر',
                        'address' => 'المنطقة الصناعية، السادس من أكتوبر',
                        'latitude' => 29.9340,
                        'longitude' => 30.9140,
                        'phone' => '+20 2 2400 0003',
                        'email' => 'october@mentmena.eg',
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
                'image' => $tenantData['image'],
                'status' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $tenant->translateOrNew('en')->name = $tenantData['name:en'];
            $tenant->translateOrNew('en')->slug = $tenantData['slug:en'];
            $tenant->translateOrNew('ar')->name = $tenantData['name:ar'];
            $tenant->translateOrNew('ar')->slug = $tenantData['slug:ar'];
            $tenant->save();

            $this->createWorkingHours($tenant);

            if (isset($tenantData['owners'])) {
                foreach ($tenantData['owners'] as $ownerData) {
                    TenantOwner::create([
                        'tenant_id' => $tenant->id,
                        'name' => $ownerData['name'],
                        'title' => $ownerData['title'],
                        'email' => $ownerData['email'],
                        'phone' => $ownerData['phone'],
                        'status' => true,
                        'image' => null,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            if (isset($tenantData['branches'])) {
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
        }

        $totalBranches = 0;
        $totalOwners = 0;
        foreach ($tenants as $tenantData) {
            if (isset($tenantData['branches'])) {
                $totalBranches += count($tenantData['branches']);
            }
            if (isset($tenantData['owners'])) {
                $totalOwners += count($tenantData['owners']);
            }
        }

        $this->seedStatistics('TenantSeeder', [
            'Tenants in definition' => count($tenants),
            'Owner records created' => $totalOwners,
            'Branch records created' => $totalBranches,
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
