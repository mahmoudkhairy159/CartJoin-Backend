<?php

declare(strict_types=1);

namespace Modules\Vendor\Database\Seeders;

use Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;
use Modules\Vendor\App\Models\Vendor;

/**
 * Seeds a couple of global vendor organizations with their default-locale
 * translations. Vendors are global entities (not tenant-scoped).
 */
class VendorSeeder extends Seeder
{
    use ReportsSeederStatistics;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $vendors = [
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
            'Rows in vendors' => Vendor::withoutGlobalScopes()->count(),
        ]);
    }
}
