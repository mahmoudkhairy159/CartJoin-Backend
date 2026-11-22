<?php

declare(strict_types=1);

namespace Modules\Storefront\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Storefront\App\Models\StorefrontDesign;
use Modules\Storefront\App\Models\StorefrontSettings;
use Modules\Tenant\App\Models\Tenant;

/**
 * Per-tenant storefront chrome: Ramadan/shipping announcement + EG socials.
 */
class StorefrontSeeder extends Seeder
{
    use ReportsSeederStatistics;

    public function run(): void
    {
        $tenants = Tenant::query()->get(['id', 'code']);

        if ($tenants->isEmpty()) {
            $this->command?->warn('StorefrontSeeder: no tenants — run TenantSeeder first.');

            return;
        }

        $created = 0;

        foreach ($tenants as $tenant) {
            $settings = StorefrontSettings::withoutGlobalScopes()->firstOrNew([
                'tenant_id' => $tenant->id,
            ]);

            $wasNew = ! $settings->exists;

            $settings->fill([
                'announcement_bar_enabled' => 1,
                'announcement_bar_text' => 'شحن مجاني داخل القاهرة والجيزة للطلبات فوق ٥٠٠ جنيه | Free Cairo & Giza shipping over 500 EGP',
                'announcement_bar_url' => '/shop',
                'maintenance_mode' => 0,
                'maintenance_message' => null,
                'cookie_consent_enabled' => 1,
                'footer_copyright_text' => '© '.date('Y').' — جميع الحقوق محفوظة | All rights reserved (Egypt)',
                'social_links' => [
                    'facebook' => 'https://www.facebook.com/',
                    'instagram' => 'https://www.instagram.com/',
                    'tiktok' => 'https://www.tiktok.com/',
                    'whatsapp' => 'https://wa.me/201000000000',
                ],
            ]);
            $settings->save();

            if ($tenant->code === 'TEN001') {
                $this->seedHomepageDesign((int) $tenant->id);
            }

            if ($wasNew) {
                $created++;
            }
        }

        $this->seedStatistics('StorefrontSeeder', [
            'Tenants' => $tenants->count(),
            'Settings created' => $created,
            'Settings in DB' => StorefrontSettings::withoutGlobalScopes()->count(),
        ]);
    }

    private function seedHomepageDesign(int $tenantId): void
    {
        $design = [
            'hero' => [
                'en' => [
                    'heading' => 'Everyday finds for your home',
                    'description' => 'Browse furniture, appliances and everyday essentials from local stores.',
                    'primary_label' => 'Shop products',
                ],
                'ar' => [
                    'heading' => 'اختيارات يومية لبيتك',
                    'description' => 'تسوّق الأثاث والأجهزة ومستلزمات البيت من المتاجر المحلية.',
                    'primary_label' => 'تسوّق المنتجات',
                ],
            ],
        ];

        StorefrontDesign::withoutGlobalScopes()->firstOrCreate(
            ['tenant_id' => $tenantId],
            ['revision' => 1, 'draft' => $design, 'published' => $design],
        );
    }
}
