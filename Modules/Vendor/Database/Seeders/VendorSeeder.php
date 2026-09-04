<?php

declare(strict_types=1);

namespace Modules\Vendor\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Core\Database\Seeders\Data\EgyptEcommerceCorporates;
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
                'slug' => 'nile-supplies',
                'email' => 'info@nile-supplies.seed.test',
                'phone' => '+201001120100',
                'website' => 'https://example.com/vendors/nile-supplies',
                'is_active' => 1,
                'en' => ['name' => 'Nile Supplies', 'description' => 'Egyptian general merchandise supplier'],
                'ar' => ['name' => 'نايل للتوريدات', 'description' => 'مورد مصري للبضائع العامة'],
            ],
            [
                'slug' => 'cairo-brands',
                'email' => 'contact@cairo-brands.seed.test',
                'phone' => '+201001120101',
                'website' => 'https://example.com/vendors/cairo-brands',
                'is_active' => 1,
                'en' => ['name' => 'Cairo Brands', 'description' => 'Cairo distributor of branded consumer goods'],
                'ar' => ['name' => 'علامات القاهرة', 'description' => 'موزع بالقاهرة للسلع الاستهلاكية ذات العلامات التجارية'],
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
