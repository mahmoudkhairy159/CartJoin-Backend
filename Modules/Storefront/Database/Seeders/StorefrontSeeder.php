<?php

declare(strict_types=1);

namespace Modules\Storefront\Database\Seeders;

use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;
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
        $tenants = Tenant::query()->get(['id']);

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
                'announcement_bar_url' => '/shipping',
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
                'custom_css' => null,
                'home_config' => [
                    'hero_title_en' => 'Shop Egypt\'s bestsellers',
                    'hero_title_ar' => 'تسوق الأكثر مبيعاً في مصر',
                    'currency' => 'EGP',
                ],
            ]);
            $settings->save();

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
}
