<?php

declare(strict_types=1);

namespace Modules\Tax\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Area\App\Models\Country;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Tax\App\Models\Tax;
use Modules\Tenant\App\Models\Tenant;

/**
 * Seeds realistic Egyptian VAT rates for every demo tenant.
 *
 * Rates reflect Egypt VAT Law No. 67/2016 (as amended by Law 149/2026):
 * - 14% standard rate on most goods and services
 * - 5% reduced rate on qualifying machinery, equipment, and medical devices
 * - 0% zero-rated exports of goods and services
 *
 * Only the standard 14% row is active so checkout's TaxResolver (most-recent
 * active row) resolves the correct general rate until tax-class selection ships.
 *
 * Idempotent by (tenant_id, code). Requires CountrySeeder + TenantSeeder.
 */
class TaxSeeder extends Seeder
{
    use ReportsSeederStatistics;

    public function run(): void
    {
        $egyptId = Country::query()->where('code', 'EG')->value('id');

        if ($egyptId === null) {
            $this->command?->warn('TaxSeeder: Egypt (EG) not found — run CountrySeeder first.');

            return;
        }

        $tenants = Tenant::query()->get(['id', 'code']);

        if ($tenants->isEmpty()) {
            $this->command?->warn('TaxSeeder: no tenants found — run TenantSeeder first.');

            return;
        }

        $created = 0;
        $updated = 0;

        foreach ($tenants as $tenant) {
            foreach ($this->taxDefinitions((int) $egyptId) as $definition) {
                $existed = Tax::withoutGlobalScopes()
                    ->where('tenant_id', $tenant->id)
                    ->where('code', $definition['code'])
                    ->exists();

                $tax = Tax::withoutGlobalScopes()->updateOrCreate(
                    [
                        'tenant_id' => $tenant->id,
                        'code' => $definition['code'],
                    ],
                    [
                        'rate' => $definition['rate'],
                        'country_id' => $definition['country_id'],
                        'is_active' => $definition['is_active'],
                    ]
                );

                $tax->translateOrNew('en')->name = $definition['name:en'];
                $tax->translateOrNew('ar')->name = $definition['name:ar'];
                $tax->save();

                $existed ? $updated++ : $created++;
            }
        }

        $this->seedStatistics('TaxSeeder', [
            'Tenants seeded' => $tenants->count(),
            'Tax rows created' => $created,
            'Tax rows updated' => $updated,
            'Egypt country_id' => $egyptId,
            'Tax rows in database' => Tax::withoutGlobalScopes()->count(),
        ]);
    }

    /**
     * @return list<array{
     *     code: string,
     *     rate: string,
     *     country_id: int,
     *     is_active: int,
     *     name:en: string,
     *     name:ar: string
     * }>
     */
    private function taxDefinitions(int $egyptId): array
    {
        return [
            [
                'code' => 'EG_VAT',
                'rate' => '14.0000',
                'country_id' => $egyptId,
                'is_active' => Tax::IS_ACTIVE,
                'name:en' => 'Egypt Standard VAT (14%)',
                'name:ar' => 'ضريبة القيمة المضافة القياسية - مصر (١٤٪)',
            ],
            [
                'code' => 'EG_VAT_REDUCED',
                'rate' => '5.0000',
                'country_id' => $egyptId,
                'is_active' => Tax::IS_INACTIVE,
                'name:en' => 'Egypt Reduced VAT (5%)',
                'name:ar' => 'ضريبة القيمة المضافة المخفضة - مصر (٥٪)',
            ],
            [
                'code' => 'EG_VAT_ZERO',
                'rate' => '0.0000',
                'country_id' => $egyptId,
                'is_active' => Tax::IS_INACTIVE,
                'name:en' => 'Egypt Zero-Rated VAT (Exports)',
                'name:ar' => 'ضريبة القيمة المضافة بنسبة صفر - مصر (صادرات)',
            ],
        ];
    }
}
