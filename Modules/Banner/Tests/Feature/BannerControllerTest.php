<?php

declare(strict_types=1);

namespace Modules\Banner\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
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

    public function test_update_stores_utc_schedule_and_accepts_relative_url_and_cleared_defaults(): void
    {
        $banner = $this->createBanner($this->tenantA->id, ['sort_order' => 5, 'link_target' => '_blank']);
        $payload = array_replace($this->validTenantPayload(), [
            'sort_order' => null,
            'link_target' => null,
            'link_url' => '/shop?search=linen',
            'starts_at' => '2026-11-20T16:00:00+02:00',
            'ends_at' => '2026-11-20T17:00:00+02:00',
        ]);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->putJson("/api/tenant/v1/banners/{$banner->id}", $payload)
            ->assertOk();

        $this->assertDatabaseHas('banners', [
            'id' => $banner->id,
            'sort_order' => 1,
            'link_target' => '_self',
            'link_url' => '/shop?search=linen',
            'starts_at' => '2026-11-20 14:00:00',
            'ends_at' => '2026-11-20 15:00:00',
        ]);
    }

    public function test_update_validates_each_new_bound_against_the_saved_schedule(): void
    {
        $banner = $this->createBanner($this->tenantA->id, [
            'starts_at' => '2026-11-20 14:00:00',
            'ends_at' => '2026-11-20 15:00:00',
        ]);
        $path = "/api/tenant/v1/banners/{$banner->id}";

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->putJson($path, $this->validTenantPayload() + ['ends_at' => '2026-11-20T13:59:00Z'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ends_at');
        $this->putJson($path, $this->validTenantPayload() + ['starts_at' => '2026-11-20T15:01:00Z'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ends_at');

        $this->assertDatabaseHas('banners', [
            'id' => $banner->id,
            'starts_at' => '2026-11-20 14:00:00',
            'ends_at' => '2026-11-20 15:00:00',
        ]);
    }

    public function test_failed_banner_update_preserves_previous_image_and_removes_staged_image(): void
    {
        Storage::fake('s3');
        $oldImage = 'banners/original.png';
        Storage::disk('s3')->put($oldImage, 'original');
        $banner = $this->createBanner($this->tenantA->id, ['image' => $oldImage]);
        $replacement = UploadedFile::fake()->create('replacement.png', 1, 'image/png');

        $stagedImage = null;
        Event::listen('eloquent.updating: '.Banner::class, static function (Banner $banner) use (&$stagedImage): bool {
            $stagedImage = $banner->image;

            return false;
        });

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->put(
                "/api/tenant/v1/banners/{$banner->id}",
                $this->validTenantPayload() + ['image' => $replacement],
                ['Accept' => 'application/json'],
            )
            ->assertStatus(500);

        $this->assertNotNull($stagedImage);
        $this->assertNotSame($oldImage, $stagedImage);
        $this->assertDatabaseHas('banners', ['id' => $banner->id, 'image' => $oldImage]);
        $this->assertSame([$oldImage], Storage::disk('s3')->allFiles('banners'));
    }

    public function test_failed_banner_deletion_preserves_its_images(): void
    {
        Storage::fake('s3');
        $desktopImage = 'banners/desktop.png';
        $mobileImage = 'banners/mobile.png';
        Storage::disk('s3')->put($desktopImage, 'desktop');
        Storage::disk('s3')->put($mobileImage, 'mobile');
        $banner = $this->createBanner($this->tenantA->id, ['image' => $desktopImage, 'mobile_image' => $mobileImage]);

        Event::listen('eloquent.deleting: '.Banner::class, static fn () => false);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->deleteJson("/api/tenant/v1/banners/{$banner->id}")
            ->assertStatus(500);

        $this->assertDatabaseHas('banners', ['id' => $banner->id, 'image' => $desktopImage, 'mobile_image' => $mobileImage]);
        Storage::disk('s3')->assertExists([$desktopImage, $mobileImage]);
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

    // --- Placement visibility after writes ---

    private function storefrontBanners(): array
    {
        return $this->actingAs($this->customerUser, 'user-api')
            ->getJson('/api/user/v1/banners/homepage_hero', ['X-Tenant-ID' => (string) $this->tenantA->id])
            ->assertOk()
            ->json('data.data');
    }

    public function test_toggle_is_active_updates_storefront_visibility(): void
    {
        $banner = $this->createBanner($this->tenantA->id, ['is_active' => 1]);

        $this->assertCount(1, $this->storefrontBanners());

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->patchJson("/api/tenant/v1/banners/{$banner->id}/toggle-is-active")
            ->assertOk();

        $this->assertEmpty($this->storefrontBanners(), 'Deactivated banner must not be served from a stale cache.');
    }

    public function test_destroy_updates_storefront_visibility(): void
    {
        $banner = $this->createBanner($this->tenantA->id, ['is_active' => 1]);

        $this->assertCount(1, $this->storefrontBanners());

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->deleteJson("/api/tenant/v1/banners/{$banner->id}")
            ->assertOk();

        $this->assertEmpty($this->storefrontBanners());
    }

    public function test_store_updates_storefront_visibility(): void
    {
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
