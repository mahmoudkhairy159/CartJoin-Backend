<?php

declare(strict_types=1);

namespace Modules\Brand\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Brand\App\Models\Brand;
use Modules\Brand\App\Models\BrandTranslation;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Tests\TestCase;

/**
 * REQ-034-006 — Admin and Tenant CRUD coverage, auth gates, and validation.
 *
 * Tests the basic CRUD lifecycle across Admin and Tenant surfaces, plus
 * authentication and validation edge cases. Does NOT duplicate the
 * dual-scoping or slug-uniqueness tests (those have their own files).
 */
class BrandControllerTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private Admin $platformAdmin;

    private TenantAdmin $tenantAdminA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantA = Tenant::create([
            'code' => 'BCTRL_A',
            'email' => 'bctrl-a@example.test',
            'phone' => '+8000000001',
            'is_active' => 1,
        ]);

        $this->tenantB = Tenant::create([
            'code' => 'BCTRL_B',
            'email' => 'bctrl-b@example.test',
            'phone' => '+8000000002',
            'is_active' => 1,
        ]);

        $this->platformAdmin = Admin::create([
            'name' => 'Platform Admin',
            'username' => 'bctrl_platform_admin',
            'email' => 'bctrl.platform@example.test',
            'phone' => '8100000001',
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
            'username' => 'bctrl_tenant_a',
            'email' => 'bctrl.tenant.a@example.test',
            'phone' => '+8200000001',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
        ]);
    }

    // ─── Helpers ─────────────────────────────────────────────────────────

    private function createBrand(int $tenantId, string $name): Brand
    {
        $brand = Brand::create([
            'tenant_id' => $tenantId,
            'is_active' => 1,
            'sort_order' => 0,
        ]);

        BrandTranslation::create([
            'brand_id' => $brand->id,
            'locale' => 'en',
            'name' => $name,
            'slug' => \Str::slug($name).'-'.$brand->id,
            'description' => "{$name} description",
        ]);

        return $brand;
    }

    public function test_reference_query_storefront_brands_accept_letter_aliases_and_keep_truncating_search(): void
    {
        $url = '/api/user/v1/brands';
        $this->withHeader('X-Tenant-ID', (string) $this->tenantA->id);
        $this->getJson($url.'?name_initial=bad&sort[]=name&search[]=bad&perPage=0')->assertUnprocessable()
            ->assertJsonValidationErrors(['name_initial', 'sort', 'search', 'per_page']);
        $this->getJson($url.'?nameInitial=A&sort=name&search='.str_repeat('a', 110).'&perPage=7')
            ->assertOk()->assertJsonPath('data.pagination.per_page', 7);
        $this->actingAs($this->platformAdmin, 'admin-api')->getJson('/api/admin/v1/brands/list-dropdown?search[]=x&is_active=bad')
            ->assertUnprocessable()->assertJsonValidationErrors(['search', 'isActive']);
    }

    public function test_storefront_pages_brands_by_the_localized_name_initial_in_its_own_tenant(): void
    {
        $first = $this->createBrand($this->tenantA->id, 'First Brand');
        $second = $this->createBrand($this->tenantA->id, 'Second Brand');
        $third = $this->createBrand($this->tenantB->id, 'Other Tenant');
        foreach ([[$first, 'لغوي'], [$second, 'ليمون'], [$third, 'لبنان']] as [$brand, $name]) {
            BrandTranslation::create([
                'brand_id' => $brand->id,
                'locale' => 'ar',
                'name' => $name,
                'slug' => 'brand-ar-'.$brand->id,
            ]);
        }

        $query = http_build_query(['name_initial' => 'ل', 'sort' => 'name', 'per_page' => 1, 'page' => 2]);
        $this->getJson('/api/user/v1/brands?'.$query, [
            'X-Tenant-ID' => (string) $this->tenantA->id,
            'Accept-Language' => 'ar',
        ])->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.id', $second->id)
            ->assertJsonPath('data.pagination.total', 2)
            ->assertJsonPath('data.pagination.current_page', 2);
    }

    // ─── Admin CRUD ────────────────────────────────────────────────────────

    public function test_admin_store_creates_brand(): void
    {
        $response = $this->actingAs($this->platformAdmin, 'admin-api')
            ->postJson('/api/admin/v1/brands', [
                'tenant_id' => $this->tenantA->id,
                'en' => ['name' => 'Brand A', 'description' => 'Test brand'],
                'ar' => ['name' => 'ماركة أ', 'description' => 'وصف اختبار'],
                'is_active' => 1,
            ]);

        // handleStore() answers 201 with a message only — no data envelope.
        $response->assertCreated();
        $this->assertDatabaseHas('brands', ['tenant_id' => $this->tenantA->id]);
    }

    public function test_admin_show_returns_brand(): void
    {
        $brand = $this->createBrand($this->tenantA->id, 'Show Brand');

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson("/api/admin/v1/brands/{$brand->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $brand->id);
    }

    public function test_admin_update_updates_brand(): void
    {
        $brand = $this->createBrand($this->tenantA->id, 'Old Brand');

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->putJson("/api/admin/v1/brands/{$brand->id}", [
                'en' => ['name' => 'Updated Brand'],
                'ar' => ['name' => 'ماركة محدثة'],
                'is_active' => 0,
            ])
            ->assertOk()
            ->assertJsonPath('message', __('brand::app.brands.updated-successfully'));
    }

    public function test_admin_destroy_deletes_brand(): void
    {
        $brand = $this->createBrand($this->tenantA->id, 'Delete Brand');

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->deleteJson("/api/admin/v1/brands/{$brand->id}")
            ->assertOk();

        $this->assertDatabaseMissing('brands', ['id' => $brand->id]);
    }

    public function test_admin_index_lists_brands(): void
    {
        $this->createBrand($this->tenantA->id, 'Brand 1');
        $this->createBrand($this->tenantA->id, 'Brand 2');

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/brands')
            ->assertOk()
            ->assertJsonStructure(['data' => ['data', 'pagination']]);
    }

    public function test_admin_toggle_is_active_flips_status(): void
    {
        $brand = $this->createBrand($this->tenantA->id, 'Toggle Brand');
        $this->assertEquals(1, $brand->fresh()->is_active);

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->patchJson("/api/admin/v1/brands/{$brand->id}/toggle-is-active")
            ->assertOk();

        $this->assertEquals(0, $brand->fresh()->is_active);
    }

    // ─── Auth ──────────────────────────────────────────────────────────────

    public function test_admin_store_requires_authentication(): void
    {
        $this->postJson('/api/admin/v1/brands', [
            'tenant_id' => $this->tenantA->id,
            'en' => ['name' => 'No Auth'],
            'ar' => ['name' => 'بدون مصادقة'],
            'is_active' => 1,
        ])->assertUnauthorized();
    }

    // ─── Validation ────────────────────────────────────────────────────────

    public function test_admin_store_validates_required_fields(): void
    {
        $this->actingAs($this->platformAdmin, 'admin-api')
            ->postJson('/api/admin/v1/brands', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['tenant_id', 'en.name', 'ar.name', 'is_active']);
    }

    public function test_admin_store_validates_tenant_exists(): void
    {
        $this->actingAs($this->platformAdmin, 'admin-api')
            ->postJson('/api/admin/v1/brands', [
                'tenant_id' => 999999,
                'en' => ['name' => 'Bad Tenant'],
                'ar' => ['name' => 'مستأجر خاطئ'],
                'is_active' => 1,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['tenant_id']);
    }

    // ─── Tenant CRUD ──────────────────────────────────────────────────────

    public function test_tenant_store_creates_brand_for_own_tenant(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/brands', [
                'en' => ['name' => 'Local Brand'],
                'ar' => ['name' => 'علامة محلية'],
                'is_active' => 1,
            ])
            ->assertCreated();

        $this->assertDatabaseHas('brands', ['tenant_id' => $this->tenantA->id]);
    }

    public function test_tenant_store_ignores_body_tenant_id(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/brands', [
                'tenant_id' => $this->tenantB->id, // should be ignored
                'en' => ['name' => 'Ignored Tenant Brand'],
                'ar' => ['name' => 'تجاهل المستأجر'],
                'is_active' => 1,
            ])
            ->assertCreated();

        $this->assertDatabaseMissing('brands', ['tenant_id' => $this->tenantB->id]);
        $this->assertDatabaseHas('brands', ['tenant_id' => $this->tenantA->id]);
    }

    public function test_tenant_toggle_is_active(): void
    {
        $brand = $this->createBrand($this->tenantA->id, 'Tenant Toggle Brand');
        $this->assertEquals(1, $brand->fresh()->is_active);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->patchJson("/api/tenant/v1/brands/{$brand->id}/toggle-is-active")
            ->assertOk();

        $this->assertEquals(0, $brand->fresh()->is_active);
    }
}
