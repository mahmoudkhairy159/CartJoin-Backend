<?php

declare(strict_types=1);

namespace Modules\Banner\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Banner\App\Enums\BannerPlacement;
use Modules\Banner\App\Models\Banner;
use Modules\Banner\App\Models\BannerTranslation;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Models\User;
use Tests\TestCase;

/**
 * REQ-038-005 — Tenant scoping: the User storefront never returns another
 * tenant's banners, and Tenant-surface access to a foreign banner → 404
 * (never 403, matching platform convention — Principle I anti-enumeration).
 */
class BannerTenantScopingTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private TenantAdmin $tenantAdminA;

    private TenantAdmin $tenantAdminB;

    private User $customerA;

    private User $customerB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantA = Tenant::create([
            'code' => 'BTSC_A',
            'email' => 'btsc-a@example.test',
            'phone' => '+8900000001',
            'is_active' => 1,
        ]);

        $this->tenantB = Tenant::create([
            'code' => 'BTSC_B',
            'email' => 'btsc-b@example.test',
            'phone' => '+8900000002',
            'is_active' => 1,
        ]);

        $this->tenantAdminA = TenantAdmin::create([
            'tenant_id' => $this->tenantA->id,
            'role_id' => TenantRole::create([
                'tenant_id' => $this->tenantA->id,
                'permission_type' => TenantRole::PERMISSION_TYPE_ALL,
            ])->id,
            'name' => 'Tenant A Admin',
            'username' => 'btsc_tenant_a',
            'email' => 'btsc.tenant.a@example.test',
            'phone' => '+8900000003',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
        ]);

        $this->tenantAdminB = TenantAdmin::create([
            'tenant_id' => $this->tenantB->id,
            'role_id' => TenantRole::create([
                'tenant_id' => $this->tenantB->id,
                'permission_type' => TenantRole::PERMISSION_TYPE_ALL,
            ])->id,
            'name' => 'Tenant B Admin',
            'username' => 'btsc_tenant_b',
            'email' => 'btsc.tenant.b@example.test',
            'phone' => '+8900000004',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
        ]);

        $this->customerA = User::create([
            'name' => 'Customer A',
            'email' => 'btsc.customer.a@example.test',
            'phone' => '+8900000005',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'tenant_id' => $this->tenantA->id,
        ]);

        $this->customerB = User::create([
            'name' => 'Customer B',
            'email' => 'btsc.customer.b@example.test',
            'phone' => '+8900000006',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'tenant_id' => $this->tenantB->id,
        ]);
    }

    private function createBanner(int $tenantId, array $overrides = []): Banner
    {
        $banner = Banner::create(array_merge([
            'tenant_id' => $tenantId,
            'placement' => BannerPlacement::HOMEPAGE_HERO->value,
            'is_active' => 1,
            'sort_order' => 0,
        ], $overrides));

        BannerTranslation::create([
            'banner_id' => $banner->id,
            'locale' => 'en',
            'title' => 'Banner '.$banner->id,
            'slug' => 'banner-'.$banner->id,
            'subtitle' => 'Subtitle',
            'description' => 'Description',
        ]);

        return $banner;
    }

    /**
     * A payload that satisfies Tenant\UpdateBannerRequest in full, so the
     * request reaches the controller and the assertion is about tenant
     * scoping rather than validation.
     */
    private function validUpdatePayload(): array
    {
        return [
            'placement' => BannerPlacement::HOMEPAGE_HERO->value,
            'is_active' => 0,
            'en' => ['title' => 'Updated', 'subtitle' => 'Updated', 'description' => 'Updated'],
            'ar' => ['title' => 'محدث', 'subtitle' => 'محدث', 'description' => 'محدث'],
        ];
    }

    // -----------------------------------------------------------------
    // User storefront scoping
    // -----------------------------------------------------------------

    public function test_user_sees_only_own_tenant_banners(): void
    {
        $bannerA = $this->createBanner($this->tenantA->id);

        $this->createBanner($this->tenantB->id);

        $response = $this->actingAs($this->customerA, 'user-api')
            ->getJson('/api/user/v1/banners/homepage_hero', ['X-Tenant-ID' => (string) $this->tenantA->id]);

        $response->assertOk();

        $data = $response->json('data.data');
        $this->assertCount(1, $data);
        $this->assertEquals($bannerA->id, $data[0]['id']);
    }

    public function test_user_sees_no_banners_from_other_tenant(): void
    {
        $this->createBanner($this->tenantB->id);

        $response = $this->actingAs($this->customerA, 'user-api')
            ->getJson('/api/user/v1/banners/homepage_hero', ['X-Tenant-ID' => (string) $this->tenantA->id]);

        $response->assertOk();

        $data = $response->json('data.data');
        $this->assertEmpty($data);
    }

    // -----------------------------------------------------------------
    // Tenant surface — cross-tenant returns 404
    // -----------------------------------------------------------------

    public function test_tenant_show_foreign_banner_returns_404(): void
    {
        $bannerB = $this->createBanner($this->tenantB->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson("/api/tenant/v1/banners/{$bannerB->id}")
            ->assertNotFound();
    }

    public function test_tenant_update_foreign_banner_returns_404(): void
    {
        $bannerB = $this->createBanner($this->tenantB->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->putJson("/api/tenant/v1/banners/{$bannerB->id}", $this->validUpdatePayload())
            ->assertNotFound();

        // The foreign record must be untouched by the rejected write.
        $this->assertDatabaseHas('banners', [
            'id' => $bannerB->id,
            'is_active' => 1,
        ]);
    }

    public function test_tenant_destroy_foreign_banner_returns_404(): void
    {
        $bannerB = $this->createBanner($this->tenantB->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->deleteJson("/api/tenant/v1/banners/{$bannerB->id}")
            ->assertNotFound();
    }

    public function test_tenant_toggle_foreign_banner_returns_404(): void
    {
        $bannerB = $this->createBanner($this->tenantB->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->patchJson("/api/tenant/v1/banners/{$bannerB->id}/toggle-is-active")
            ->assertNotFound();
    }

    // -----------------------------------------------------------------
    // Tenant surface — own banner returns 200
    // -----------------------------------------------------------------

    public function test_tenant_show_own_banner_succeeds(): void
    {
        $bannerA = $this->createBanner($this->tenantA->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson("/api/tenant/v1/banners/{$bannerA->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $bannerA->id);
    }

    public function test_tenant_update_own_banner_succeeds(): void
    {
        $bannerA = $this->createBanner($this->tenantA->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->putJson("/api/tenant/v1/banners/{$bannerA->id}", $this->validUpdatePayload())
            ->assertOk();

        $this->assertDatabaseHas('banners', [
            'id' => $bannerA->id,
            'is_active' => 0,
        ]);
    }

    public function test_tenant_destroy_own_banner_succeeds(): void
    {
        $bannerA = $this->createBanner($this->tenantA->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->deleteJson("/api/tenant/v1/banners/{$bannerA->id}")
            ->assertOk();

        $this->assertDatabaseMissing('banners', ['id' => $bannerA->id]);
    }
}
