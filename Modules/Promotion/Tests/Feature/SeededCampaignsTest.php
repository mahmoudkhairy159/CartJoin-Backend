<?php

declare(strict_types=1);

namespace Modules\Promotion\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Banner\App\Enums\BannerDestinationType;
use Modules\Banner\App\Enums\BannerPlacement;
use Modules\Banner\App\Models\Banner;
use Modules\Banner\Database\Seeders\BannerSeeder;
use Modules\Category\App\Models\Category;
use Modules\Product\App\Models\Product;
use Modules\Promotion\App\Enums\PromotionStatus;
use Modules\Promotion\App\Models\Promotion;
use Modules\Promotion\App\Services\PromotionPriceResolver;
use Modules\Promotion\Database\Seeders\PromotionSeeder;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

/**
 * The demo promotions and banners must behave like a real tenant's campaigns:
 * the live promotion discounts the products its banners advertise, and banners
 * link inside the store on their campaign's dates.
 */
class SeededCampaignsTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    /** @var array<string, int> */
    private array $products = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'code' => 'SEEDED_CAMPAIGNS',
            'email' => 'seeded-campaigns@example.test',
            'phone' => '+201000009620',
            'is_active' => 1,
        ]);

        foreach (['clothing-footwear', 'innerwear', 'bookcases', 'home-furniture'] as $slug) {
            Category::create(['tenant_id' => $this->tenant->id, 'is_active' => 1, 'en' => ['name' => ucfirst($slug), 'slug' => $slug]]);
        }

        foreach ([
            'womens-eva-medical-slippers-comfort-originals',
            'winter-womens-inner-trousers-omr-cotton',
            'fresh-no-frost-fridge-426l-fnt-ms540liwg',
            'upholstered-bed-gray-200x100',
            'grad-bookcase-white-100x140x30',
            'display-niche-white-5-shelves-30x141x30',
        ] as $slug) {
            $this->products[$slug] = (int) Product::factory()->create(['tenant_id' => $this->tenant->id, 'slug' => $slug])->id;
        }
    }

    public function test_exactly_one_promotion_is_live_and_it_discounts_its_advertised_products(): void
    {
        $this->seed([PromotionSeeder::class, BannerSeeder::class]);

        $promotions = Promotion::withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->get();
        $this->assertCount(5, $promotions);
        $this->assertEqualsCanonicalizing(
            [PromotionStatus::ACTIVE, PromotionStatus::ACTIVE, PromotionStatus::DRAFT, PromotionStatus::ENDED, PromotionStatus::CANCELLED],
            $promotions->pluck('status')->all(),
        );

        $resolver = app(PromotionPriceResolver::class);
        $slippers = $resolver->resolve($this->tenant->id, $this->products['womens-eva-medical-slippers-comfort-originals'], now());
        $this->assertNotNull($slippers);
        $this->assertTrue($slippers->eligible);
        $this->assertSame('percentage', $slippers->rewardType);
        $this->assertSame('15', $slippers->rewardPayload['value']);

        // Products outside the live promotion are not discounted by it.
        $fridge = $resolver->resolve($this->tenant->id, $this->products['fresh-no-frost-fridge-426l-fnt-ms540liwg'], now());
        $this->assertFalse($fridge?->eligible ?? false);

        // The scheduled promotion takes over once Winter Comfort has ended.
        $fridgeWeek = $resolver->resolve($this->tenant->id, $this->products['fresh-no-frost-fridge-426l-fnt-ms540liwg'], now()->addDays(12));
        $this->assertTrue($fridgeWeek?->eligible ?? false);
        $this->assertSame('8', $fridgeWeek->rewardPayload['value']);
    }

    public function test_banners_link_inside_the_store_on_their_campaign_dates(): void
    {
        $this->seed([PromotionSeeder::class, BannerSeeder::class]);

        $banners = Banner::withoutGlobalScopes()->with('translations')->where('tenant_id', $this->tenant->id)->get()
            ->keyBy(fn (Banner $banner): string => (string) $banner->translate('en')?->slug);

        $this->assertCount(8, $banners);
        foreach ($banners as $banner) {
            // In-store destination, or an internal path; never an outside site.
            $this->assertTrue(
                $banner->destination_type !== null || str_starts_with((string) $banner->link_url, '/'),
                'Banner links must stay inside the store.',
            );
            $this->assertFalse(str_starts_with((string) $banner->link_url, 'http'));
            $this->assertSame('_self', $banner->link_target);
            $this->assertNotEmpty($banner->translate('ar')?->title);
        }

        $winter = $banners['winter-comfort'];
        $promotion = Promotion::withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->where('name', PromotionSeeder::WINTER_COMFORT)->firstOrFail();
        $this->assertSame(BannerPlacement::HOMEPAGE_PROMO, $winter->placement);
        $this->assertSame(BannerDestinationType::CATEGORY, $winter->destination_type);
        $this->assertStringStartsWith('/shop?categoryId=', (string) $winter->link_url);
        $this->assertTrue($winter->starts_at->equalTo($promotion->starts_at));
        $this->assertTrue($winter->ends_at->equalTo($promotion->ends_at));

        $side = $banners['medical-slippers'];
        $this->assertSame(BannerDestinationType::PRODUCT, $side->destination_type);
        $this->assertSame($this->products['womens-eva-medical-slippers-comfort-originals'], (int) $side->destination_id);

        $this->assertTrue($banners['back-to-school-study-corners']->ends_at->isPast());
        $this->assertTrue($banners['winter-innerwear-arrivals']->starts_at->isFuture());
        $this->assertSame(0, (int) $banners['fresh-fridge-spotlight']->is_active);
    }

    public function test_reseeding_rewrites_the_legacy_demo_rows_instead_of_duplicating_them(): void
    {
        $legacy = new Banner;
        $legacy->tenant_id = $this->tenant->id;
        $legacy->placement = BannerPlacement::HOMEPAGE_HERO;
        $legacy->link_url = 'https://tawheedwnour.com';
        $legacy->is_active = 1;
        $legacy->translateOrNew('en')->title = 'Ramadan Home Essentials';
        $legacy->translateOrNew('en')->slug = 'ramadan-home-essentials';
        $legacy->save();
        Promotion::create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Egypt Free Shipping Boost 10%',
            'type' => 'percentage_discount',
            'status' => PromotionStatus::ACTIVE->value,
            'priority' => 10,
            'is_stackable' => false,
        ]);

        $this->seed([PromotionSeeder::class, BannerSeeder::class]);
        $this->seed([PromotionSeeder::class, BannerSeeder::class]);

        $this->assertSame(8, Banner::withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->count());
        $this->assertSame(5, Promotion::withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->count());
        $this->assertSame('home-refresh-mdf-line', $legacy->fresh()?->translate('en')?->slug);
        $this->assertFalse(Banner::withoutGlobalScopes()->where('link_url', 'like', 'http%')->exists());
    }
}
