<?php

namespace Modules\Banner\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Banner\App\Enums\BannerPlacement;

class BannerDatabaseSeeder extends Seeder
{
    /**
     * Realistic marketplace campaign banners inspired by common public retail
     * campaign patterns (Amazon deals, IKEA room inspiration, Nike running,
     * Sephora beauty edits). We store only copy/link metadata here; image upload
     * assets remain nullable until the media pipeline attaches S3 keys.
     */
    public function run(): void
    {
        $tenantIds = DB::table('tenants')->where('is_active', 1)->orderBy('id')->limit(6)->pluck('id');
        if ($tenantIds->isEmpty()) {
            return;
        }

        $now = now()->utc();
        $existingSeederBannerIds = DB::table('banners')
            ->where('created_by_type', 'seeder')
            ->pluck('id');

        if ($existingSeederBannerIds->isNotEmpty()) {
            DB::table('banner_translations')->whereIn('banner_id', $existingSeederBannerIds)->delete();
            DB::table('banners')->whereIn('id', $existingSeederBannerIds)->delete();
        }

        $campaigns = [
            [BannerPlacement::HOMEPAGE_HERO, 'Ramadan Home Essentials', 'Fresh kitchen, grocery, and home picks for Ramadan hosting.', 'https://www.ikea.com/'],
            [BannerPlacement::HOMEPAGE_PROMO, 'Back-to-School Tech Week', 'Laptops, tablets, headphones, and desk upgrades with limited-time savings.', 'https://www.amazon.com/deals'],
            [BannerPlacement::CATEGORY_TOP, 'Summer Sports Drop', 'Performance sneakers, breathable apparel, and training accessories.', 'https://www.nike.com/'],
            [BannerPlacement::PRODUCT_PAGE_SIDE, 'Beauty Routine Refresh', 'Skincare, fragrance, and makeup favorites selected for daily routines.', 'https://www.sephora.com/'],
            [BannerPlacement::POPUP, 'Free Delivery Weekend', 'Checkout today and unlock delivery perks on eligible marketplace orders.', 'https://www.amazon.com/'],
            [BannerPlacement::SIDEBAR_STICKY, 'Smart Home Upgrade', 'Connected lighting, speakers, cameras, and everyday automation bundles.', 'https://store.google.com/'],
        ];

        foreach ($tenantIds as $index => $tenantId) {
            [$placement, $title, $description, $link] = $campaigns[$index % count($campaigns)];
            $bannerId = DB::table('banners')->insertGetId([
                'tenant_id' => $tenantId,
                'image' => null,
                'mobile_image' => null,
                'link_url' => $link,
                'link_target' => '_blank',
                'placement' => $placement->value,
                'sort_order' => $index + 1,
                'is_active' => 1,
                'starts_at' => $now->copy()->subDays(2 + $index),
                'ends_at' => $now->copy()->addDays(14 + $index),
                'created_by_type' => 'seeder',
                'created_by_id' => null,
                'updated_by_type' => 'seeder',
                'updated_by_id' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $this->translation($bannerId, 'en', $title, $description);
            $this->translation($bannerId, 'ar', $this->arabicTitle($index), $this->arabicDescription($index));
        }
    }

    private function translation(int $bannerId, string $locale, string $title, string $description): void
    {
        DB::table('banner_translations')->insert([
            'banner_id' => $bannerId,
            'locale' => $locale,
            'title' => $title,
            'slug' => Str::slug($title),
            'subtitle' => $locale === 'en' ? 'Curated marketplace campaign' : 'حملة سوق مختارة',
            'description' => $description,
        ]);
    }

    private function arabicTitle(int $index): string
    {
        return [
            'أساسيات رمضان للمنزل',
            'أسبوع تقنيات العودة للدراسة',
            'تشكيلة الرياضة الصيفية',
            'تجديد روتين الجمال',
            'عطلة توصيل مجاني',
            'ترقية المنزل الذكي',
        ][$index % 6];
    }

    private function arabicDescription(int $index): string
    {
        return [
            'اختيارات للمطبخ والبقالة والمنزل لاستضافة رمضانية مميزة.',
            'أجهزة لابتوب وتابلت وسماعات وتجهيزات مكتب بعروض محدودة.',
            'أحذية أداء وملابس خفيفة وإكسسوارات تدريب.',
            'منتجات عناية وبخور ومكياج مختارة للاستخدام اليومي.',
            'أكمل طلبك اليوم واستفد من مزايا التوصيل على المنتجات المؤهلة.',
            'إضاءة ومكبرات وكاميرات وحزم أتمتة يومية للمنزل.',
        ][$index % 6];
    }
}
