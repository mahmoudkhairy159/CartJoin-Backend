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

    public const DEMO_SLUG = 'tawheed-w-nour';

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
                'slug' => self::DEMO_SLUG,
                'email' => 'info@tawheedwnour.test',
                'phone' => '+201****0100',
                'website' => 'https://tawheedwnour.com',
                'is_active' => 1,
                'en' => ['name' => 'Tawheed & Nour', 'description' => 'Egyptian home appliances and furniture store'],
                'ar' => ['name' => 'التوحيد والنور', 'description' => 'متجر مصري للأجهزة الكهربائية والأثاث المنزلي'],
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
}
