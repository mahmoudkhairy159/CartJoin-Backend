<?php

declare(strict_types=1);

namespace Modules\Storefront\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Modules\Banner\App\Enums\BannerPlacement;
use Modules\Banner\App\Models\Banner;
use Modules\Storefront\App\Support\StorefrontCacheKeys;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

class StorefrontBannerCompositionTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_home_refreshes_scheduled_banners_while_the_page_cache_is_warm(): void
    {
        $now = now()->startOfSecond();
        $this->travelTo($now);

        $tenant = Tenant::create([
            'code' => 'BANNER_COMPOSITION',
            'email' => 'banner-composition@example.test',
            'phone' => '+966500123009',
            'is_active' => 1,
        ]);
        $banner = Banner::create([
            'tenant_id' => $tenant->id,
            'placement' => BannerPlacement::HOMEPAGE_HERO,
            'is_active' => 1,
            'image' => 'https://images.example.test/desktop.jpg',
            'mobile_image' => 'https://images.example.test/mobile.jpg',
            'link_url' => '/shop?search=linen',
            'link_target' => '_blank',
            'starts_at' => $now->copy()->addSeconds(5),
            'ends_at' => $now->copy()->addSeconds(10),
            'en' => ['title' => 'Linen'],
            'ar' => ['title' => 'كتان', 'subtitle' => 'مجموعة جديدة'],
        ]);
        $private = Banner::create([
            'tenant_id' => $tenant->id,
            'placement' => BannerPlacement::HOMEPAGE_HERO,
            'is_active' => 1,
            'starts_at' => $now->copy()->addSeconds(1),
            'en' => ['title' => 'Private creative'],
        ]);
        $private->forceFill(['is_published' => 0])->save();
        $banner->forceFill([
            'published_snapshot' => $banner->publicationSnapshot(),
            'starts_at' => $now->copy()->addSecond(),
        ])->save();
        $headers = ['X-Tenant-ID' => (string) $tenant->id];
        // Symfony's synthetic request defaults to an English Accept-Language header.
        $queryHeaders = $headers + ['Accept-Language' => null];
        $path = '/api/user/v1/storefront/home';
        $hero = 'data.banners.homepage_hero';
        $section = 'data.sections.0.banners';

        $this->getJson($path.'?locale=ar', $queryHeaders)
            ->assertOk()
            ->assertJsonPath($hero, [])
            ->assertJsonPath('data.banner_schedule.server_time', $now->toISOString())
            ->assertJsonPath('data.banner_schedule.next_start_at', $now->copy()->addSeconds(5)->toISOString())
            ->assertJsonMissing(['title' => 'Private creative'])
            ->assertJsonPath($section, []);

        $this->assertSame('ar', app()->getLocale());
        $cacheKey = StorefrontCacheKeys::home((int) $tenant->id, 'ar', 0);
        $this->assertContains($cacheKey, Cache::get(StorefrontCacheKeys::registry((int) $tenant->id), []));
        $cachedPage = Cache::get($cacheKey);
        $this->assertIsArray($cachedPage);
        $this->assertArrayNotHasKey('banners', $cachedPage);
        $this->assertArrayNotHasKey('banners', $cachedPage['sections'][0]);

        $staleBanner = [['id' => -1]];
        $cachedPage['banners'] = ['homepage_hero' => $staleBanner];
        $cachedPage['sections'][0]['banners'] = $staleBanner;
        Cache::put($cacheKey, $cachedPage, StorefrontCacheKeys::TTL_SECONDS);

        $this->travelTo($now->copy()->addSeconds(5));
        $this->getJson($path.'?locale=ar', $queryHeaders)
            ->assertOk()
            ->assertJsonPath($hero.'.0.id', $banner->id)
            ->assertJsonPath('data.banner_schedule.next_start_at', null)
            ->assertJsonPath($hero.'.0.alt_text', 'كتان')
            ->assertJsonPath($hero.'.0.mobile_image_url', 'https://images.example.test/mobile.jpg')
            ->assertJsonPath($hero.'.0.link_url', '/shop?search=linen')
            ->assertJsonPath($hero.'.0.url', '/shop?search=linen')
            ->assertJsonPath($hero.'.0.link_target', '_blank')
            ->assertJsonPath($hero.'.0.subtitle', 'مجموعة جديدة')
            ->assertJsonPath($hero.'.0.placement', 'homepage_hero')
            ->assertJsonPath($section.'.0.id', $banner->id);

        $this->travelTo($now->copy()->addSeconds(10));
        $this->getJson($path, $headers + ['Accept-Language' => 'ar-EG'])
            ->assertOk()
            ->assertJsonPath($hero.'.0.id', $banner->id);

        $this->travelTo($now->copy()->addSeconds(11));
        $this->getJson($path.'?locale=ar', $queryHeaders)
            ->assertOk()
            ->assertJsonPath($hero, [])
            ->assertJsonPath($section, []);

        $this->assertSame($cachedPage, Cache::get($cacheKey));
        $this->assertArrayNotHasKey('banner_schedule', $cachedPage);
    }
}
