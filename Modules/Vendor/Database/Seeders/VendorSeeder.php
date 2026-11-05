<?php

declare(strict_types=1);

namespace Modules\Vendor\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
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
        $vendors = $this->singleVendor();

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

    /**
     * @return list<array<string, mixed>>
     */
    private function singleVendor(): array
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
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
}
