<?php

declare(strict_types=1);

namespace Modules\Banner\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Modules\Banner\App\Contracts\BannerDestinationServiceInterface;
use Modules\Banner\App\Enums\BannerDestinationType;
use Modules\Banner\App\Enums\BannerPlacement;
use Modules\Banner\App\Models\Banner;
use Modules\Category\App\Models\Category;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\FlashSale\App\Models\FlashSale;
use Modules\Product\App\Models\Product;
use Modules\Promotion\App\Models\Promotion;
use Modules\Promotion\Database\Seeders\PromotionSeeder;
use Modules\Tenant\App\Models\Tenant;

/**
 * Seeds bilingual storefront banners that behave like a real tenant's campaigns:
 *
 * - every banner links inside the store (category, product or flash sale), never
 *   to an outside site;
 * - a banner that promises a discount points at the flash sale or promotion that
 *   actually grants it, and runs on that campaign's own dates;
 * - the set covers each placement and each state an admin meets: live, scheduled,
 *   draft (inactive) and ended.
 *
 * Idempotent by (tenant_id, English slug); rows from the earlier demo set are
 * found by their legacy slugs and rewritten in place. Runs after CategorySeeder,
 * ProductSeeder, FlashSaleSeeder and PromotionSeeder.
 */
class BannerSeeder extends Seeder
{
    use ReportsSeederStatistics;

    private const IMAGE_BASE = 'https://app-cart-join.mahmoud-khairy.com/seed/tawheed-w-nour/';

    public function run(): void
    {
        $tenants = Tenant::query()->get(['id']);

        if ($tenants->isEmpty()) {
            $this->command?->warn('BannerSeeder: no tenants found — run TenantSeeder first.');

            return;
        }

        $created = 0;
        $updated = 0;
        $unlinked = 0;
        $now = Carbon::now('UTC');
        $destinations = app(BannerDestinationServiceInterface::class);

        foreach ($tenants as $tenant) {
            $tenantId = (int) $tenant->id;

            foreach ($this->bannerDefinitions() as $definition) {
                $banner = $this->existingBanner($tenantId, [$definition['slug'], ...$definition['legacy_slugs']]);
                $existed = $banner !== null;

                if ($banner === null) {
                    $banner = new Banner;
                    $banner->tenant_id = $tenantId;
                }

                [$type, $key] = $definition['destination'];
                $destinationId = $this->destinationId($tenantId, $type, $key);
                [$startsAt, $endsAt] = $this->window($tenantId, $definition['window'], $now);

                $banner->destination_type = $destinationId === null ? null : $type;
                $banner->destination_id = $destinationId;
                // Mirror what the tenant API stores: the destination's current public
                // URL. /shop is the fallback when the record it points at was not seeded.
                $banner->link_url = $destinationId === null
                    ? '/shop'
                    : $destinations->publicUrl($tenantId, $type, $destinationId, null);
                $banner->link_target = '_self';
                $banner->image = $definition['image'] === null ? null : self::IMAGE_BASE.$definition['image'];
                $banner->mobile_image = null;
                $banner->placement = $definition['placement'];
                $banner->sort_order = $definition['sort_order'];
                $banner->is_active = $definition['is_active'];
                $banner->starts_at = $startsAt;
                $banner->ends_at = $endsAt;

                foreach (['en', 'ar'] as $locale) {
                    $translation = $banner->translateOrNew($locale);
                    $translation->title = $definition["title:{$locale}"];
                    $translation->slug = $locale === 'en' ? $definition['slug'] : $definition['slug'].'-ar';
                    $translation->subtitle = $definition["subtitle:{$locale}"];
                    $translation->description = $definition["description:{$locale}"];
                }

                $banner->save();

                $existed ? $updated++ : $created++;
                if ($destinationId === null) {
                    $unlinked++;
                }
            }
        }

        $this->seedStatistics('BannerSeeder', [
            'Tenants seeded' => $tenants->count(),
            'Banners created' => $created,
            'Banners updated' => $updated,
            'Banners without a resolvable destination' => $unlinked,
            'Banners in database' => Banner::withoutGlobalScopes()->count(),
        ]);
    }

    /**
     * @param  list<string>  $slugs
     */
    private function existingBanner(int $tenantId, array $slugs): ?Banner
    {
        foreach ($slugs as $slug) {
            $banner = Banner::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereHas('translations', fn ($query) => $query->where('locale', 'en')->where('slug', $slug))
                ->first();

            if ($banner !== null) {
                return $banner;
            }
        }

        return null;
    }

    private function destinationId(int $tenantId, BannerDestinationType $type, string $key): ?int
    {
        $id = match ($type) {
            BannerDestinationType::CATEGORY => Category::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereHas('translations', fn ($query) => $query->where('locale', 'en')->where('slug', $key))
                ->value('id'),
            BannerDestinationType::PRODUCT => Product::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('slug', $key)
                ->value('id'),
            BannerDestinationType::FLASH_SALE => $this->flashSale($tenantId, $key)?->getKey(),
            BannerDestinationType::PAGE => null,
        };

        return $id === null ? null : (int) $id;
    }

    private function flashSale(int $tenantId, string $slug): ?FlashSale
    {
        return FlashSale::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereHas('translations', fn ($query) => $query->where('locale', 'en')->where('slug', $slug))
            ->first();
    }

    /**
     * A banner advertising a flash sale or promotion runs on that campaign's own
     * dates; everything else uses day offsets from the seed time.
     *
     * @param  array{0: string, 1: string|int, 2?: int}  $window
     * @return array{0: Carbon, 1: Carbon}
     */
    private function window(int $tenantId, array $window, Carbon $now): array
    {
        if ($window[0] === 'days') {
            return [$now->copy()->addDays((int) $window[1]), $now->copy()->addDays((int) $window[2])];
        }

        $campaign = $window[0] === 'flash_sale'
            ? $this->flashSale($tenantId, (string) $window[1])
            : Promotion::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('name', (string) $window[1])
                ->first();

        if ($campaign?->starts_at !== null && $campaign?->ends_at !== null) {
            return [Carbon::parse($campaign->starts_at, 'UTC'), Carbon::parse($campaign->ends_at, 'UTC')];
        }

        // The advertised campaign was not seeded: a plausible two-week run.
        return [$now->copy()->subDay(), $now->copy()->addDays(14)];
    }

    /**
     * @return list<array{
     *     slug: string,
     *     legacy_slugs: list<string>,
     *     title:en: string,
     *     subtitle:en: string,
     *     description:en: string,
     *     title:ar: string,
     *     subtitle:ar: string,
     *     description:ar: string,
     *     destination: array{0: BannerDestinationType, 1: string},
     *     image: string|null,
     *     placement: BannerPlacement,
     *     sort_order: int,
     *     is_active: int,
     *     window: array{0: string, 1: string|int, 2?: int}
     * }>
     */
    private function bannerDefinitions(): array
    {
        return [
            // Live hero: the MDF-line flash sale (FlashSaleSeeder `home-refresh-deals`, 15%).
            [
                'slug' => 'home-refresh-mdf-line',
                'legacy_slugs' => ['ramadan-home-essentials'],
                'title:en' => 'Home Refresh: 15% Off Our MDF Line',
                'subtitle:en' => 'Wardrobes, beds and dressers from our own workshop',
                'description:en' => 'Limited-time prices on Tawheed & Nour House pieces in white, beige and brown finishes.',
                'title:ar' => 'تجديد المنزل: خصم 15% على خط الـ MDF',
                'subtitle:ar' => 'دواليب وأسرّة وتسريحات من ورشتنا الخاصة',
                'description:ar' => 'أسعار لفترة محدودة على قطع بيت توحيد ونور بتشطيبات أبيض وبيج وبني.',
                'destination' => [BannerDestinationType::FLASH_SALE, 'home-refresh-deals'],
                'image' => 'product-08.png',
                'placement' => BannerPlacement::HOMEPAGE_HERO,
                'sort_order' => 1,
                'is_active' => 1,
                'window' => ['flash_sale', 'home-refresh-deals'],
            ],
            // Live promo: the appliances flash sale (FlashSaleSeeder `48-hour-electronics-rush`, 18%).
            [
                'slug' => 'appliances-rush',
                'legacy_slugs' => ['back-to-school-tech-week'],
                'title:en' => 'Appliances Rush: 18% Off',
                'subtitle:en' => 'Water heaters, room heaters and fridges',
                'description:en' => 'Beauty instant heaters, Luxsell quartz heaters and Fresh no-frost fridges while flash-sale stock lasts.',
                'title:ar' => 'عرض الأجهزة: خصم 18%',
                'subtitle:ar' => 'سخانات مياه ودفايات وثلاجات',
                'description:ar' => 'سخانات بيوتي الفورية ودفايات لوكسيل الكوارتز وثلاجات فريش نوفروست حتى نفاد كمية العرض.',
                'destination' => [BannerDestinationType::FLASH_SALE, '48-hour-electronics-rush'],
                'image' => 'product-01.webp',
                'placement' => BannerPlacement::HOMEPAGE_PROMO,
                'sort_order' => 1,
                'is_active' => 1,
                'window' => ['flash_sale', '48-hour-electronics-rush'],
            ],
            // Live promo: the promotion that discounts slippers and inner trousers.
            [
                'slug' => 'winter-comfort',
                'legacy_slugs' => [],
                'title:en' => 'Winter Comfort, 15% Off',
                'subtitle:en' => 'Medical slippers and cotton base layers',
                'description:en' => 'Comfort Originals EVA slippers and Omr Cotton inner trousers, discounted at checkout.',
                'title:ar' => 'دفء الشتاء بخصم 15%',
                'subtitle:ar' => 'شباشب طبية وملابس داخلية قطنية',
                'description:ar' => 'شباشب كومفورت أوريجينالز وبناطيل عمر قطن الداخلية، والخصم يُطبق عند الدفع.',
                'destination' => [BannerDestinationType::CATEGORY, 'clothing-footwear'],
                'image' => 'product-13.jpg',
                'placement' => BannerPlacement::HOMEPAGE_PROMO,
                'sort_order' => 2,
                'is_active' => 1,
                'window' => ['promotion', PromotionSeeder::WINTER_COMFORT],
            ],
            // Ended promo: kept for the admin list and reporting history.
            [
                'slug' => 'back-to-school-study-corners',
                'legacy_slugs' => [],
                'title:en' => 'Back to School: Study Corners',
                'subtitle:en' => 'Bookcases and display niches for every room',
                'description:en' => 'Graduated bookcases and five-shelf niches that keep books and school things in order.',
                'title:ar' => 'العودة للمدارس: ركن المذاكرة',
                'subtitle:ar' => 'مكتبات وأنيش عرض لكل غرفة',
                'description:ar' => 'مكتبات مدرجة وأنيش بخمسة أرفف لترتيب الكتب وأدوات المدرسة.',
                'destination' => [BannerDestinationType::CATEGORY, 'bookcases'],
                'image' => 'product-05.png',
                'placement' => BannerPlacement::HOMEPAGE_PROMO,
                'sort_order' => 3,
                'is_active' => 1,
                'window' => ['promotion', PromotionSeeder::BACK_TO_SCHOOL],
            ],
            // Evergreen category header.
            [
                'slug' => 'bedroom-furniture-edit',
                'legacy_slugs' => ['summer-sports-drop'],
                'title:en' => 'The Bedroom Edit',
                'subtitle:en' => 'Beds, wardrobes and dressers made to last',
                'description:en' => 'Furnish the whole bedroom from one line, with matching finishes and delivery across Egypt.',
                'title:ar' => 'تشكيلة غرفة النوم',
                'subtitle:ar' => 'أسرّة ودواليب وتسريحات تعيش طويلًا',
                'description:ar' => 'جهّز غرفة النوم كاملة من خط واحد بتشطيبات متناسقة وتوصيل لكل محافظات مصر.',
                'destination' => [BannerDestinationType::CATEGORY, 'home-furniture'],
                'image' => 'product-09.png',
                'placement' => BannerPlacement::CATEGORY_TOP,
                'sort_order' => 1,
                'is_active' => 1,
                'window' => ['days', -30, 60],
            ],
            // Product-page side banner for the discounted slippers.
            [
                'slug' => 'medical-slippers',
                'legacy_slugs' => ['beauty-routine-refresh'],
                'title:en' => 'Comfort Starts at Your Feet',
                'subtitle:en' => 'Medical EVA slippers, 15% off this season',
                'description:en' => 'Light, flexible Comfort Originals slippers with a cushioned medical sole.',
                'title:ar' => 'الراحة تبدأ من قدميك',
                'subtitle:ar' => 'شباشب طبية بنعل إيفا بخصم 15% هذا الموسم',
                'description:ar' => 'شباشب كومفورت أوريجينالز خفيفة ومرنة بنعل طبي مريح.',
                'destination' => [BannerDestinationType::PRODUCT, 'womens-eva-medical-slippers-comfort-originals'],
                'image' => 'product-13.jpg',
                'placement' => BannerPlacement::PRODUCT_PAGE_SIDE,
                'sort_order' => 1,
                'is_active' => 1,
                'window' => ['promotion', PromotionSeeder::WINTER_COMFORT],
            ],
            // Scheduled popup: announces new stock, no discount claim.
            [
                'slug' => 'winter-innerwear-arrivals',
                'legacy_slugs' => ['free-delivery-weekend'],
                'title:en' => 'New In: Winter Innerwear',
                'subtitle:en' => 'Cotton base layers in every size',
                'description:en' => 'Fresh Omr Cotton stock lands this week, warm layers for school runs and cold mornings.',
                'title:ar' => 'وصل حديثًا: ملابس الشتاء الداخلية',
                'subtitle:ar' => 'طبقات قطنية بكل المقاسات',
                'description:ar' => 'كمية جديدة من عمر قطن تصل هذا الأسبوع، طبقات دافئة للمدرسة والصباح البارد.',
                'destination' => [BannerDestinationType::CATEGORY, 'innerwear'],
                'image' => null,
                'placement' => BannerPlacement::POPUP,
                'sort_order' => 1,
                'is_active' => 1,
                'window' => ['days', 3, 10],
            ],
            // Draft (inactive) sticky banner the merchant is still preparing.
            [
                'slug' => 'fresh-fridge-spotlight',
                'legacy_slugs' => ['smart-home-upgrade'],
                'title:en' => 'Fresh No-Frost 426L',
                'subtitle:en' => 'Digital control and room for the whole family',
                'description:en' => 'The Fresh FNT-MS540 keeps food fresh longer with no-frost cooling and a digital display.',
                'title:ar' => 'ثلاجة فريش نوفروست 426 لتر',
                'subtitle:ar' => 'تحكم ديجيتال ومساحة تكفي العائلة',
                'description:ar' => 'ثلاجة فريش FNT-MS540 تحافظ على الطعام أطول بتبريد نوفروست وشاشة ديجيتال.',
                'destination' => [BannerDestinationType::PRODUCT, 'fresh-no-frost-fridge-426l-fnt-ms540liwg'],
                'image' => 'product-03.jpg',
                'placement' => BannerPlacement::SIDEBAR_STICKY,
                'sort_order' => 1,
                'is_active' => 0,
                'window' => ['days', 14, 45],
            ],
        ];
    }
}
