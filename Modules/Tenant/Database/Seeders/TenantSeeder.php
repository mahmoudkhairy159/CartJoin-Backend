<?php

declare(strict_types=1);

namespace Modules\Tenant\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Area\App\Models\City;
use Modules\Area\App\Models\Country;
use Modules\Core\App\Contracts\WorkingHoursServiceInterface;
use Modules\Core\App\Enums\WeekDay;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Currency\App\Models\Currency;
use Modules\Tenant\App\Enums\TenantTypeEnum;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantSetting;

/**
 * Seeds exactly ONE tenant: TEN001 (Tawheed & Nour).
 *
 * Single-tenant demo profile: every downstream data seeder loops over
 * Tenant::query()->get(), so restricting this seeder to one row collapses
 * the whole seeded dataset onto tenant id 1 without touching any of them.
 */
class TenantSeeder extends Seeder
{
    use ReportsSeederStatistics;

    public function run(): void
    {
        $tenants = $this->singleTenant();

        $settingsDefaults = $this->resolveSettingsDefaults();

        foreach ($tenants as $tenantData) {
            $tenant = Tenant::query()->firstOrCreate(
                ['code' => $tenantData['code']],
                [
                    'type' => $tenantData['type'],
                    'email' => $tenantData['email'],
                    'phone' => $tenantData['phone'],
                'image' => 'https://app-cart-join.mahmoud-khairy.com/seed/tawheed-w-nour/logo.png',
                    'is_active' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );

            $tenant->translateOrNew('en')->name = $tenantData['name:en'];
            $tenant->translateOrNew('en')->slug = $tenantData['slug:en'];
            $tenant->translateOrNew('ar')->name = $tenantData['name:ar'];
            $tenant->translateOrNew('ar')->slug = $tenantData['slug:ar'];
            $tenant->save();

            $this->createWorkingHours($tenant);
            $this->createSettings($tenant, $settingsDefaults);

            // Branches and their addresses are seeded by TenantBranchSeeder,
            // which runs next.
        }

        $this->seedStatistics('TenantSeeder', [
            'Tenants in definition' => count($tenants),
            'Tenants in database' => Tenant::count(),
            'Tenant settings rows' => TenantSetting::count(),
        ]);
    }

    /**
     * The single demo tenant. TEN001 keeps id 1 (first insert).
     *
     * @return list<array<string, mixed>>
     */
    private function singleTenant(): array
    {
        return [
            [
                'code' => 'TEN001',
                'type' => TenantTypeEnum::RETAILER,
                'name:en' => 'Tawheed & Nour',
                'name:ar' => 'التوحيد والنور',
                'slug:en' => 'tawheed-w-nour',
                'slug:ar' => 'التوحيد-والنور',
                'email' => 'admin@tawheedwnour.test',
                'phone' => '+201****0001',
                'owners' => [
                    [
                        'name' => 'Tawheed & Nour Operations',
                        'title' => 'Store Operations Manager',
                        'email' => 'operations@tawheedwnour.test',
                        'phone' => '+201****0002',
                    ],
                ],
            ],
        ];
    }

    /**
     * Shared, query-once defaults for the seeded tenant's settings row.
     *
     * @return array<string, mixed>
     */
    private function resolveSettingsDefaults(): array
    {
        $country = Country::query()->where('code', 'EG')->first(['id']);

        $city = $country === null ? null : City::query()
            ->where('country_id', $country->id)
            ->whereTranslation('name', 'Cairo', 'en')
            ->first(['id', 'state_id']);

        return [
            'currency_id' => Currency::query()->where('code', 'EGP')->value('id'),
            'shipping_origin_country_id' => $country?->id,
            'shipping_origin_state_id' => $city?->state_id,
            'shipping_origin_city_id' => $city?->id,
        ];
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

    /**
     * Fill in the settings row TenantObserver::created() already provisioned.
     * TaxSeeder / TaxObserver mirrors the resulting rate onto this row.
     *
     * @param  array<string, mixed>  $defaults
     */
    private function createSettings(Tenant $tenant, array $defaults): void
    {
        $setting = TenantSetting::query()->firstOrNew(['tenant_id' => $tenant->id]);

        $setting->fill($defaults + [
            'tenant_id' => $tenant->id,
            'allow_guest_checkout' => 1,
            'vendor_marketplace_enabled' => 1,
            'return_window_days' => 14,
            'vendor_product_auto_publish' => 0,
            'review_auto_approve' => 0,
            'seo_sitemap_change_frequency' => 'weekly',
            'seo_noindex_out_of_stock' => 0,
        ]);

        $setting->save();
    }
}
