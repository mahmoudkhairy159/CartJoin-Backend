<?php

declare(strict_types=1);

namespace Modules\Banner\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Modules\Banner\App\Enums\BannerPlacement;
use Modules\Banner\App\Models\Banner;
use Modules\Banner\App\Models\BannerTranslation;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Tests\TestCase;

/**
 * REQ-038-005 — Banner scheduling window behaviour on the storefront.
 *
 * Tests that the User `showByPlacement` endpoint correctly excludes
 * not-yet-active and expired banners, includes active banners, and
 * orders by sort_order. Uses the array cache driver (configured in
 * phpunit.xml) so prior cache entries cannot leak between tests.
 */
class BannerSchedulingTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private User $customerUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'code' => 'BSCH_T',
            'email' => 'bsch@example.test',
            'phone' => '+8800000001',
            'is_active' => 1,
        ]);

        $this->customerUser = User::create([
            'name' => 'Customer',
            'email' => 'bsch.customer@example.test',
            'phone' => '+8800000002',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'tenant_id' => $this->tenant->id,
        ]);
    }

    private function createBanner(array $overrides = []): Banner
    {
        $banner = Banner::create(array_merge([
            'tenant_id' => $this->tenant->id,
            'placement' => BannerPlacement::HOMEPAGE_HERO->value,
            'is_active' => 1,
            'sort_order' => 0,
        ], $overrides));

        BannerTranslation::create([
            'banner_id' => $banner->id,
            'locale' => 'en',
            'title' => 'Banner ' . $banner->id,
            'slug' => 'banner-' . $banner->id,
            'subtitle' => 'Subtitle',
            'description' => 'Description',
        ]);

        return $banner;
    }

    private function showPlacement(string $placement = 'homepage_hero'): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->customerUser, 'user-api')
            ->getJson("/api/user/v1/banners/{$placement}");
    }

    // --- Active window ---

    public function test_active_banner_is_returned(): void
    {
        $this->createBanner([
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addHour(),
            'sort_order' => 0,
        ]);

        $response = $this->showPlacement();
        $response->assertOk();

        $data = $response->json('data');
        $this->assertNotEmpty($data);
    }

    public function test_banner_without_dates_is_returned(): void
    {
        // No starts_at / ends_at means always eligible
        $this->createBanner();

        $response = $this->showPlacement();
        $response->assertOk();

        $data = $response->json('data');
        $this->assertNotEmpty($data);
    }

    public function test_banners_are_ordered_by_sort_order(): void
    {
        $this->createBanner(['sort_order' => 10, 'title_override' => 'Z']);
        $this->createBanner(['sort_order' => 1, 'title_override' => 'A']);
        $this->createBanner(['sort_order' => 5, 'title_override' => 'M']);

        $response = $this->showPlacement();
        $response->assertOk();

        $data = $response->json('data');
        $this->assertCount(3, $data);
        // Verify ordering: sort_order 1, 5, 10
        $sortOrders = array_column($data, 'sort_order');
        $this->assertEquals([1, 5, 10], $sortOrders);
    }

    // --- Not-yet-active (starts_at in the future) ---

    public function test_not_yet_active_banner_is_excluded(): void
    {
        $this->createBanner([
            'starts_at' => now()->addHour(),
            'ends_at' => now()->addDay(),
        ]);

        $response = $this->showPlacement();
        $response->assertOk();

        $data = $response->json('data');
        $this->assertEmpty($data);
    }

    // --- Expired (ends_at in the past) ---

    public function test_expired_banner_is_excluded(): void
    {
        $this->createBanner([
            'starts_at' => now()->subDay(),
            'ends_at' => now()->subHour(),
        ]);

        $response = $this->showPlacement();
        $response->assertOk();

        $data = $response->json('data');
        $this->assertEmpty($data);
    }

    // --- Mixed: active and inactive ---

    public function test_only_active_window_banners_are_returned(): void
    {
        $active = $this->createBanner([
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addHour(),
            'sort_order' => 0,
        ]);

        $this->createBanner([
            'starts_at' => now()->addHour(),
            'sort_order' => 1,
        ]);

        $this->createBanner([
            'ends_at' => now()->subHour(),
            'sort_order' => 2,
        ]);

        $response = $this->showPlacement();
        $response->assertOk();

        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertEquals($active->id, $data[0]['id']);
    }

    // --- Inactive banner ---

    public function test_inactive_banner_is_excluded(): void
    {
        $this->createBanner([
            'is_active' => 0,
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addHour(),
        ]);

        $response = $this->showPlacement();
        $response->assertOk();

        $data = $response->json('data');
        $this->assertEmpty($data);
    }

    // --- Wrong placement ---

    public function test_banners_for_different_placement_are_not_returned(): void
    {
        $this->createBanner([
            'placement' => BannerPlacement::POPUP->value,
        ]);

        $response = $this->showPlacement('homepage_hero');
        $response->assertOk();

        $data = $response->json('data');
        $this->assertEmpty($data);
    }

    // --- Invalid placement key ---

    public function test_invalid_placement_returns_404(): void
    {
        $this->actingAs($this->customerUser, 'user-api')
            ->getJson('/api/user/v1/banners/invalid_placement')
            ->assertNotFound();
    }
}
