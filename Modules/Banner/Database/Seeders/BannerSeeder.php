<?php

declare(strict_types=1);

namespace Modules\Banner\Database\Seeders;

use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Modules\Banner\App\Enums\BannerPlacement;
use Modules\Banner\App\Models\Banner;
use Modules\Tenant\App\Models\Tenant;

/**
 * Seeds realistic bilingual marketplace banners for every demo tenant.
 *
 * Idempotent by (tenant_id, English slug). Requires TenantSeeder.
 */
class BannerSeeder extends Seeder
{
    use ReportsSeederStatistics;

    public function run(): void
    {
        $tenants = Tenant::query()->get(['id']);

        if ($tenants->isEmpty()) {
            $this->command?->warn('BannerSeeder: no tenants found — run TenantSeeder first.');

            return;
        }

        $created = 0;
        $updated = 0;
        $now = Carbon::now('UTC');

        foreach ($tenants as $tenant) {
            foreach ($this->bannerDefinitions() as $definition) {
                $banner = Banner::withoutGlobalScopes()
                    ->where('tenant_id', $tenant->id)
                    ->whereHas('translations', function ($query) use ($definition): void {
                        $query->where('locale', 'en')
                            ->where('slug', $definition['slug']);
                    })
                    ->first();

                $existed = $banner !== null;

                if ($banner === null) {
                    $banner = new Banner;
                    $banner->tenant_id = $tenant->id;
                }

                $banner->link_url = $definition['link_url'];
                $banner->link_target = '_blank';
                $banner->placement = $definition['placement'];
                $banner->sort_order = $definition['sort_order'];
                $banner->is_active = $definition['is_active'];
                $banner->starts_at = $now->copy()->addDays($definition['starts_offset_days']);
                $banner->ends_at = $now->copy()->addDays($definition['ends_offset_days']);

                $banner->translateOrNew('en')->title = $definition['title:en'];
                $banner->translateOrNew('en')->slug = $definition['slug'];
                $banner->translateOrNew('en')->subtitle = $definition['subtitle:en'];
                $banner->translateOrNew('en')->description = $definition['description:en'];
                $banner->translateOrNew('ar')->title = $definition['title:ar'];
                $banner->translateOrNew('ar')->slug = $definition['slug'].'-ar';
                $banner->translateOrNew('ar')->subtitle = $definition['subtitle:ar'];
                $banner->translateOrNew('ar')->description = $definition['description:ar'];
                $banner->save();

                $existed ? $updated++ : $created++;
            }
        }

        $this->seedStatistics('BannerSeeder', [
            'Tenants seeded' => $tenants->count(),
            'Banners created' => $created,
            'Banners updated' => $updated,
            'Banners in database' => Banner::withoutGlobalScopes()->count(),
        ]);
    }

    /**
     * @return list<array{
     *     slug: string,
     *     title:en: string,
     *     subtitle:en: string,
     *     description:en: string,
     *     title:ar: string,
     *     subtitle:ar: string,
     *     description:ar: string,
     *     link_url: string,
     *     placement: BannerPlacement,
     *     sort_order: int,
     *     is_active: int,
     *     starts_offset_days: int,
     *     ends_offset_days: int
     * }>
     */
    private function bannerDefinitions(): array
    {
        return [
            [
                'slug' => 'ramadan-home-essentials',
                'title:en' => 'Ramadan Home Essentials',
                'subtitle:en' => 'Everything for welcoming family and friends',
                'description:en' => 'Discover cookware, serveware, lighting and pantry favorites selected for Ramadan gatherings.',
                'title:ar' => 'أساسيات المنزل في رمضان',
                'subtitle:ar' => 'كل ما تحتاجه لاستقبال العائلة والأصدقاء',
                'description:ar' => 'اكتشف أدوات الطهي والتقديم والإضاءة ومستلزمات المطبخ المختارة لتجمعات رمضان.',
                'link_url' => 'https://www.ikea.com',
                'placement' => BannerPlacement::HOMEPAGE_HERO,
                'sort_order' => 1,
                'is_active' => 1,
                'starts_offset_days' => -7,
                'ends_offset_days' => 21,
            ],
            [
                'slug' => 'back-to-school-tech-week',
                'title:en' => 'Back-to-School Tech Week',
                'subtitle:en' => 'Study smarter with dependable everyday technology',
                'description:en' => 'Save on laptops, tablets, headphones and desk accessories for the new term.',
                'title:ar' => 'أسبوع تقنيات العودة للدراسة',
                'subtitle:ar' => 'ابدأ الدراسة بذكاء مع تقنيات موثوقة',
                'description:ar' => 'وفر على أجهزة اللابتوب والتابلت والسماعات وإكسسوارات المكتب للفصل الجديد.',
                'link_url' => 'https://www.amazon.com/deals',
                'placement' => BannerPlacement::HOMEPAGE_PROMO,
                'sort_order' => 2,
                'is_active' => 1,
                'starts_offset_days' => -2,
                'ends_offset_days' => 14,
            ],
            [
                'slug' => 'summer-sports-drop',
                'title:en' => 'Summer Sports Drop',
                'subtitle:en' => 'Fresh performance gear for every workout',
                'description:en' => 'Shop breathable apparel, running shoes and training accessories built for warm-weather sessions.',
                'title:ar' => 'تشكيلة الرياضة الصيفية',
                'subtitle:ar' => 'معدات أداء جديدة لكل تمرين',
                'description:ar' => 'تسوق الملابس الخفيفة وأحذية الجري وإكسسوارات التدريب المناسبة للأجواء الحارة.',
                'link_url' => 'https://www.nike.com',
                'placement' => BannerPlacement::CATEGORY_TOP,
                'sort_order' => 1,
                'is_active' => 1,
                'starts_offset_days' => 1,
                'ends_offset_days' => 30,
            ],
            [
                'slug' => 'beauty-routine-refresh',
                'title:en' => 'Beauty Routine Refresh',
                'subtitle:en' => 'Daily care picks for skin, hair and fragrance',
                'description:en' => 'Explore skincare, makeup, haircare and fragrance favorites for an effortless daily routine.',
                'title:ar' => 'تجديد روتين الجمال',
                'subtitle:ar' => 'اختيارات يومية للعناية بالبشرة والشعر والعطور',
                'description:ar' => 'اكتشف منتجات العناية بالبشرة والمكياج والشعر والعطور لروتين يومي سهل.',
                'link_url' => 'https://www.sephora.com',
                'placement' => BannerPlacement::PRODUCT_PAGE_SIDE,
                'sort_order' => 1,
                'is_active' => 1,
                'starts_offset_days' => -1,
                'ends_offset_days' => 12,
            ],
            [
                'slug' => 'free-delivery-weekend',
                'title:en' => 'Free Delivery Weekend',
                'subtitle:en' => 'More shopping, no delivery fee on eligible orders',
                'description:en' => 'Complete an eligible marketplace order this weekend and enjoy complimentary delivery.',
                'title:ar' => 'عطلة نهاية أسبوع بتوصيل مجاني',
                'subtitle:ar' => 'تسوق أكثر دون رسوم توصيل على الطلبات المؤهلة',
                'description:ar' => 'أكمل طلبًا مؤهلًا من السوق هذا الأسبوع واستمتع بالتوصيل المجاني.',
                'link_url' => 'https://www.amazon.com',
                'placement' => BannerPlacement::POPUP,
                'sort_order' => 1,
                'is_active' => 1,
                'starts_offset_days' => 3,
                'ends_offset_days' => 6,
            ],
            [
                'slug' => 'smart-home-upgrade',
                'title:en' => 'Smart Home Upgrade',
                'subtitle:en' => 'Simple automation for a more helpful home',
                'description:en' => 'Connect lighting, speakers, cameras and thermostats with practical smart-home bundles.',
                'title:ar' => 'ترقية المنزل الذكي',
                'subtitle:ar' => 'أتمتة بسيطة لمنزل أكثر راحة',
                'description:ar' => 'اربط الإضاءة والسماعات والكاميرات وأجهزة التحكم بحزم منزل ذكي عملية.',
                'link_url' => 'https://store.google.com',
                'placement' => BannerPlacement::SIDEBAR_STICKY,
                'sort_order' => 1,
                'is_active' => 0,
                'starts_offset_days' => 10,
                'ends_offset_days' => 40,
            ],
        ];
    }
}
