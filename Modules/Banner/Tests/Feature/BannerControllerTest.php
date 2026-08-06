<?php

declare(strict_types=1);

namespace Modules\Banner\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Banner\App\Enums\BannerPlacement;
use Modules\Banner\App\Models\Banner;
use Modules\Banner\App\Models\BannerTranslation;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Models\User;
use Tests\TestCase;

/**
 * REQ-038-005 — Admin and Tenant CRUD coverage, auth gates, and validation.
 *
 * Tests the basic CRUD lifecycle across Admin and Tenant surfaces, plus
 * authentication and validation edge cases. Does NOT duplicate the
 * scheduling or tenant-scoping tests (those have their own files).
 */
class BannerControllerTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private Admin $platformAdmin;

    private TenantAdmin $tenantAdminA;

    private User $customerUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantA = Tenant::create([
            'code' => 'BCT_A',
            'email' => 'bct-a@example.test',
            'phone' => '+8600000001',
            'is_active' => 1,
        ]);

        $this->tenantB = Tenant::create([
            'code' => 'BCT_B',
            'email' => 'bct-b@example.test',
            'phone' => '+8600000002',
            'is_active' => 1,
        ]);

        $this->platformAdmin = Admin::create([
            'name' => 'Platform Admin',
            'username' => 'bct_platform_admin',
            'email' => 'bct.platform@example.test',
            'phone' => '8600000003',
            'password' => 'Sup3rSecret!1',
            'role_id' => Role::create(['permission_type' => Role::PERMISSION_TYPE_ALL])->id,
            'is_active' => 1,
        ]);

        $this->tenantAdminA = TenantAdmin::create([
            'tenant_id' => $this->tenantA->id,
            'role_id' => TenantRole::create([
                'tenant_id' => $this->tenantA->id,
                'permission_type' => TenantRole::PERMISSION_TYPE_ALL,
            ])->id,
            'name' => 'Tenant A Admin',
            'username' => 'bct_tenant_a',
            'email' => 'bct.tenant.a@example.test',
            'phone' => '+8600000004',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
        ]);

        $this->customerUser = User::create([
            'name' => 'Customer',
            'email' => 'bct.customer@example.test',
            'phone' => '+8600000005',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'tenant_id' => $this->tenantA->id,
        ]);
    }

    // --- Helpers ---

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
            'title' => 'Test Banner '.$banner->id,
            'slug' => 'test-banner-'.$banner->id,
            'subtitle' => 'Test subtitle',
            'description' => 'Test description',
        ]);

        return $banner;
    }

    private function validAdminPayload(int $tenantId): array
    {
        return [
            'tenant_id' => $tenantId,
            'placement' => BannerPlacement::HOMEPAGE_HERO->value,
            'is_active' => 1,
            'link_target' => '_self',
            'en' => [
                'title' => 'Admin Banner',
                'subtitle' => 'Admin Subtitle',
                'description' => 'Admin description',
            ],
            'ar' => [
                'title' => 'بنر المدير',
                'subtitle' => 'عنوان فرعي',
                'description' => 'وصف المدير',
            ],
        ];
    }

    private function validTenantPayload(): array
    {
        return [
            'placement' => BannerPlacement::HOMEPAGE_PROMO->value,
            'is_active' => 1,
            'link_target' => '_self',
            'en' => [
                'title' => 'Tenant Banner',
                'subtitle' => 'Tenant Subtitle',
                'description' => 'Tenant description',
            ],
            'ar' => [
                'title' => 'بنر المستأجر',
                'subtitle' => 'عنوان فرعي',
                'description' => 'وصف المستأجر',
            ],
        ];
    }

    // --- Admin CRUD ---

    public function test_admin_store_creates_banner(): void
    {
        $response = $this->actingAs($this->platformAdmin, 'admin-api')
            ->postJson('/api/admin/v1/banners', $this->validAdminPayload($this->tenantA->id));

        // handleStore() replies with messageResponse() — a message envelope
        // with no `data` key — so assert the message and the persisted row.
        $response->assertCreated()
            ->assertJsonPath('message', __('banner::app.banners.created-successfully'));

        $this->assertDatabaseHas('banners', [
            'tenant_id' => $this->tenantA->id,
            'placement' => BannerPlacement::HOMEPAGE_HERO->value,
        ]);
        $this->assertDatabaseHas('banner_translations', ['title' => 'Admin Banner']);
    }

    public function test_admin_show_returns_banner(): void
    {
        $banner = $this->createBanner($this->tenantA->id);

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson("/api/admin/v1/banners/{$banner->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $banner->id);
    }

    public function test_admin_update_updates_banner(): void
    {
        $banner = $this->createBanner($this->tenantA->id);

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->putJson("/api/admin/v1/banners/{$banner->id}", [
                'placement' => BannerPlacement::SIDEBAR_STICKY->value,
                'is_active' => 0,
                'en' => [
                    'title' => 'Updated Admin Banner',
                    'subtitle' => 'Updated Subtitle',
                    'description' => 'Updated description',
                ],
                'ar' => [
                    'title' => 'بنر محدث',
                    'subtitle' => 'عنوان فرعي محدث',
                    'description' => 'وصف محدث',
                ],
            ])
            ->assertOk()
            ->assertJsonPath('message', __('banner::app.banners.updated-successfully'));
    }

    public function test_admin_destroy_deletes_banner(): void
    {
        $banner = $this->createBanner($this->tenantA->id);

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->deleteJson("/api/admin/v1/banners/{$banner->id}")
            ->assertOk();

        $this->assertDatabaseMissing('banners', ['id' => $banner->id]);
    }

    public function test_admin_index_lists_banners(): void
    {
        $this->createBanner($this->tenantA->id);
        $this->createBanner($this->tenantA->id);

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/banners')
            ->assertOk()
            ->assertJsonStructure(['data' => ['data', 'pagination']]);
    }

    public function test_admin_toggle_is_active_flips_status(): void
    {
        $banner = $this->createBanner($this->tenantA->id, ['is_active' => 1]);
        $this->assertEquals(1, $banner->fresh()->is_active);

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->patchJson("/api/admin/v1/banners/{$banner->id}/toggle-is-active")
            ->assertOk();

        $this->assertEquals(0, $banner->fresh()->is_active);
    }

    // --- Auth ---

    public function test_admin_store_requires_authentication(): void
    {
        $this->postJson('/api/admin/v1/banners', $this->validAdminPayload($this->tenantA->id))
            ->assertUnauthorized();
    }

    public function test_tenant_store_requires_authentication(): void
    {
        $this->postJson('/api/tenant/v1/banners', $this->validTenantPayload())
            ->assertUnauthorized();
    }

    public function test_user_show_by_placement_requires_authentication(): void
    {
        $this->getJson('/api/user/v1/banners/homepage_hero')
            ->assertUnauthorized();
    }

    // --- Validation ---

    public function test_admin_store_validates_required_fields(): void
    {
        $this->actingAs($this->platformAdmin, 'admin-api')
            ->postJson('/api/admin/v1/banners', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['tenant_id', 'en.title', 'placement', 'is_active']);
    }

    public function test_admin_store_validates_tenant_exists(): void
    {
        $this->actingAs($this->platformAdmin, 'admin-api')
            ->postJson('/api/admin/v1/banners', [
                'tenant_id' => 999999,
                'en' => ['title' => 'Bad Tenant'],
                'placement' => BannerPlacement::HOMEPAGE_HERO->value,
                'is_active' => 1,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['tenant_id']);
    }

    public function test_admin_store_validates_placement_is_valid(): void
    {
        $this->actingAs($this->platformAdmin, 'admin-api')
            ->postJson('/api/admin/v1/banners', array_merge(
                $this->validAdminPayload($this->tenantA->id),
                ['placement' => 99],
            ))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['placement']);
    }

    // --- Tenant CRUD ---

    public function test_tenant_store_creates_banner_for_own_tenant(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/banners', $this->validTenantPayload())
            ->assertCreated();

        $this->assertDatabaseHas('banners', ['tenant_id' => $this->tenantA->id]);
    }

    public function test_tenant_store_ignores_body_tenant_id(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/banners', array_merge(
                $this->validTenantPayload(),
                ['tenant_id' => $this->tenantB->id], // should be ignored
            ))
            ->assertCreated();

        $this->assertDatabaseMissing('banners', ['tenant_id' => $this->tenantB->id]);
        $this->assertDatabaseHas('banners', ['tenant_id' => $this->tenantA->id]);
    }

    public function test_tenant_toggle_is_active(): void
    {
        $banner = $this->createBanner($this->tenantA->id, ['is_active' => 1]);
        $this->assertEquals(1, $banner->fresh()->is_active);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->patchJson("/api/tenant/v1/banners/{$banner->id}/toggle-is-active")
            ->assertOk();

        $this->assertEquals(0, $banner->fresh()->is_active);
    }

    public function test_tenant_index_lists_own_banners(): void
    {
        $this->createBanner($this->tenantA->id);
        $this->createBanner($this->tenantA->id);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/banners')
            ->assertOk()
            ->assertJsonStructure(['data' => ['data', 'pagination']]);
    }

    // --- Cache invalidation ---
    //
    // The storefront endpoint caches per tenant+placement for 10 minutes, so
    // every write must flush that key. These tests prime the cache through the
    // real endpoint, perform a write, then re-read to prove the flush happened.

    private function storefrontBanners(): array
    {
        return $this->actingAs($this->customerUser, 'user-api')
            ->getJson('/api/user/v1/banners/homepage_hero')
            ->assertOk()
            ->json('data.data');
    }

    public function test_toggle_is_active_invalidates_storefront_cache(): void
    {
        $banner = $this->createBanner($this->tenantA->id, ['is_active' => 1]);

        $this->assertCount(1, $this->storefrontBanners(), 'Cache primed with the active banner.');

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->patchJson("/api/tenant/v1/banners/{$banner->id}/toggle-is-active")
            ->assertOk();

        $this->assertEmpty($this->storefrontBanners(), 'Deactivated banner must not be served from a stale cache.');
    }

    public function test_destroy_invalidates_storefront_cache(): void
    {
        $banner = $this->createBanner($this->tenantA->id, ['is_active' => 1]);

        $this->assertCount(1, $this->storefrontBanners());

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->deleteJson("/api/tenant/v1/banners/{$banner->id}")
            ->assertOk();

        $this->assertEmpty($this->storefrontBanners());
    }

    public function test_store_invalidates_storefront_cache(): void
    {
        // Prime the cache while the placement is empty.
        $this->assertEmpty($this->storefrontBanners());

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/banners', array_merge(
                $this->validTenantPayload(),
                ['placement' => BannerPlacement::HOMEPAGE_HERO->value],
            ))
            ->assertCreated();

        $this->assertCount(1, $this->storefrontBanners(), 'A newly created banner must not be hidden by a stale empty cache.');
    }

    // --- 404 ---

    public function test_admin_show_returns_404_for_missing_banner(): void
    {
        $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/banners/999999')
            ->assertNotFound();
    }

    public function test_admin_toggle_returns_404_for_missing_banner(): void
    {
        $this->actingAs($this->platformAdmin, 'admin-api')
            ->patchJson('/api/admin/v1/banners/999999/toggle-is-active')
            ->assertNotFound();
    }

    public function test_admin_update_returns_404_for_missing_banner(): void
    {
        $this->actingAs($this->platformAdmin, 'admin-api')
            ->putJson('/api/admin/v1/banners/999999', [
                'placement' => BannerPlacement::HOMEPAGE_HERO->value,
                'is_active' => 1,
                'en' => ['title' => 'Missing'],
                'ar' => ['title' => 'مفقود'],
            ])
            ->assertNotFound();
    }
}
