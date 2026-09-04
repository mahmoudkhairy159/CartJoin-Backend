<?php

declare(strict_types=1);

namespace Modules\Vendor\Database\Seeders;

use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Core\Database\Seeders\Data\EgyptEcommerceCorporates;
use Illuminate\Database\Seeder;
use Modules\Vendor\App\Models\Vendor;

/**
 * Seeds global vendor organizations with their default-locale translations.
 * Vendors are global entities (not tenant-scoped).
 */
class VendorSeeder extends Seeder
{
    use ReportsSeederStatistics;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $vendors = array_merge($this->legacyVendors(), $this->egyptEcommerceVendors());

        foreach ($vendors as $vendor) {
            $translations = [
                'en' => $vendor['en'],
                'ar' => $vendor['ar'],
            ];
            unset($vendor['en'], $vendor['ar']);

            Vendor::withoutGlobalScopes()->updateOrCreate(
                ['email' => $vendor['email']],
                array_merge($vendor, $translations)
            );
        }

        $this->seedStatistics('VendorSeeder', [
            'Vendors seeded' => count($vendors),
            'Legacy vendors' => 2,
            'Egypt e-commerce vendors' => 50,
            'Rows in vendors' => Vendor::withoutGlobalScopes()->count(),
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function legacyVendors(): array
    {
        return [
            [
                'slug' => 'acme-supplies',
                'email' => 'info@acmesupplies.com',
                'phone' => '+12025550100',
                'website' => 'https://acmesupplies.com',
                'is_active' => 1,
                'en' => ['name' => 'Acme Supplies', 'description' => 'General merchandise supplier'],
                'ar' => ['name' => 'أكمي للإمدادات', 'description' => 'مورد بضائع عامة'],
            ],
            [
                'slug' => 'global-brands',
                'email' => 'contact@globalbrands.com',
                'phone' => '+12025550101',
                'website' => 'https://globalbrands.com',
                'is_active' => 1,
                'en' => ['name' => 'Global Brands', 'description' => 'Distributor of branded goods'],
                'ar' => ['name' => 'العلامات العالمية', 'description' => 'موزع للسلع ذات العلامات التجارية'],
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function egyptEcommerceVendors(): array
    {
        $vendors = [];

        foreach (EgyptEcommerceCorporates::all() as $i => $corp) {
            $vendors[] = [
                'slug' => $corp['slug'].'-vendor',
                'email' => 'vendor@'.$corp['domain'],
                'phone' => EgyptEcommerceCorporates::seedPhone($i + 4, 21),
                'website' => $corp['website'],
                'is_active' => 1,
                'en' => [
                    'name' => $corp['name_en'],
                    'description' => $corp['description_en'],
                ],
                'ar' => [
                    'name' => $corp['name_ar'],
                    'description' => $corp['description_ar'],
                ],
            ];
        }

        return $vendors;
    }
}
