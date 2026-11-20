<?php

declare(strict_types=1);

namespace Modules\Category\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Category\App\Models\Category;
use Modules\Category\App\Models\CategoryTranslation;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Models\User;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\Vendor;
use Modules\Vendor\App\Models\VendorTranslation;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorRole;
use Tests\TestCase;

/**
 * REQ-033-001 — Tenant scoping for single-record reads and toggle-is-active.
 *
 * Verifies that Tenant/Vendor/User surfaces use repository-level tenant scoping
 * via findOneByIdForTenant(), so a cross-tenant category access returns 404.
 */
class CategoryTenantScopingTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private Category $categoryA;

    private Category $categoryB;

    private TenantAdmin $tenantAdminA;

    private User $userA;

    private VendorAdmin $vendorAdminA;

    private Admin $platformAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantA = Tenant::create([
            'code' => 'CAT_A',
            'email' => 'cat-a@example.test',
            'phone' => '+4000000001',
            'is_active' => 1,
        ]);

        $this->tenantB = Tenant::create([
            'code' => 'CAT_B',
            'email' => 'cat-b@example.test',
            'phone' => '+4000000002',
            'is_active' => 1,
        ]);

        $this->categoryA = $this->createCategory($this->tenantA->id, 'Cat A Root');
        $this->categoryB = $this->createCategory($this->tenantB->id, 'Cat B Root');

        $this->tenantAdminA = TenantAdmin::create([
            'tenant_id' => $this->tenantA->id,
            'role_id' => TenantRole::create([
                'tenant_id' => $this->tenantA->id,
                'permission_type' => TenantRole::PERMISSION_TYPE_ALL,
            ])->id,
            'name' => 'Tenant A Admin',
            'username' => 'cat_tenant_a',
            'email' => 'cat.tenant.a@example.test',
            'phone' => '+4100000001',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
        ]);

        $this->userA = User::create([
            'tenant_id' => $this->tenantA->id,
            'name' => 'User A',
            'username' => 'cat_user_a',
            'email' => 'cat.user.a@example.test',
            'phone' => '+4200000001',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
        ]);

        $vendor = Vendor::create([
            'slug' => 'cat-vendor-a',
            'email' => 'cat.vendor.a@example.test',
            'phone' => '+4300000001',
            'is_active' => 1,
        ]);
        VendorTranslation::create([
            'vendor_id' => $vendor->id,
            'locale' => 'en',
            'name' => 'Vendor A',
            'description' => 'Vendor A Desc',
        ]);

        $this->vendorAdminA = VendorAdmin::create([
            'vendor_id' => $vendor->id,
            'role_id' => VendorRole::create([
                'vendor_id' => $vendor->id,
                'permission_type' => VendorRole::PERMISSION_TYPE_ALL,
            ])->id,
            'name' => 'Vendor Admin A',
            'email' => 'cat.vendor.admin.a@example.test',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
        ]);

        // Link vendor to tenantA so resolvedTenantId works
        \DB::table('tenant_vendors')->insert([
            'tenant_id' => $this->tenantA->id,
            'vendor_id' => $vendor->id,
            // tenant_vendors.status is the int-backed TenantVendorStatus;
            // the string never matched, so the workspace read as unapproved.
            'status' => TenantVendorStatus::APPROVED->value,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->platformAdmin = Admin::create([
            'name' => 'Platform Admin',
            'username' => 'cat_platform_admin',
            'email' => 'cat.platform@example.test',
            'phone' => '4400000001',
            'password' => 'Sup3rSecret!1',
            'role_id' => Role::create(['permission_type' => Role::PERMISSION_TYPE_ALL])->id,
            'is_active' => 1,
        ]);
    }

    // ─── Tenant Surface ──────────────────────────────────────────────────

    public function test_tenant_show_returns_own_category(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson("/api/tenant/v1/category/categories/{$this->categoryA->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $this->categoryA->id);
    }

    public function test_tenant_show_returns_404_for_cross_tenant_category(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson("/api/tenant/v1/category/categories/{$this->categoryB->id}")
            ->assertNotFound()
            ->assertJsonPath('success', false);
    }

    public function test_tenant_show_returns_404_for_missing_category(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/category/categories/999999')
            ->assertNotFound();
    }

    public function test_tenant_update_returns_404_for_cross_tenant_category(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->putJson("/api/tenant/v1/category/categories/{$this->categoryB->id}", [
                'en' => ['name' => 'Updated', 'slug' => 'updated-slug'],
                'ar' => ['name' => 'محدث', 'slug' => 'updated-slug-ar'],
                'is_active' => 1,
            ])
            ->assertNotFound();
    }

    public function test_tenant_destroy_returns_404_for_cross_tenant_category(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->deleteJson("/api/tenant/v1/category/categories/{$this->categoryB->id}")
            ->assertNotFound();
    }

    public function test_tenant_toggle_active_scoped_to_own_tenant(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->patchJson("/api/tenant/v1/category/categories/{$this->categoryA->id}/toggle-is-active")
            ->assertOk();

        $this->assertDatabaseHas('categories', [
            'id' => $this->categoryA->id,
            'is_active' => 0,
        ]);
    }

    public function test_tenant_toggle_active_returns_404_for_cross_tenant(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->patchJson("/api/tenant/v1/category/categories/{$this->categoryB->id}/toggle-is-active")
            ->assertNotFound();

        // categoryB's is_active should be unchanged
        $this->assertDatabaseHas('categories', [
            'id' => $this->categoryB->id,
            'is_active' => 1,
        ]);
    }

    // ─── Vendor Surface ──────────────────────────────────────────────────

    public function test_vendor_show_returns_own_active_category(): void
    {
        // The vendor surface resolves its workspace from X-Tenant-ID; without
        // it the request is unresolvable and answers 404 like any other
        // out-of-scope read.
        $this->actingAs($this->vendorAdminA, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson("/api/vendor/v1/category/categories/{$this->categoryA->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $this->categoryA->id);
    }

    public function test_vendor_show_returns_404_for_cross_tenant_category(): void
    {
        $this->actingAs($this->vendorAdminA, 'vendor-api')
            ->getJson("/api/vendor/v1/category/categories/{$this->categoryB->id}")
            ->assertNotFound();
    }

    public function test_vendor_show_returns_404_for_inactive_category(): void
    {
        $this->categoryA->update(['is_active' => 0]);

        $this->actingAs($this->vendorAdminA, 'vendor-api')
            ->getJson("/api/vendor/v1/category/categories/{$this->categoryA->id}")
            ->assertNotFound();
    }

    // ─── User Surface ────────────────────────────────────────────────────

    public function test_user_show_returns_own_active_category(): void
    {
        $this->actingAs($this->userA, 'user-api')
            ->withHeader('X-Tenant-ID', (string) $this->categoryA->tenant_id)
            ->getJson("/api/user/v1/category/categories/{$this->categoryA->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $this->categoryA->id);
    }

    public function test_user_show_returns_404_for_cross_tenant_category(): void
    {
        $this->actingAs($this->userA, 'user-api')
            ->withHeader('X-Tenant-ID', (string) $this->categoryA->tenant_id)
            ->getJson("/api/user/v1/category/categories/{$this->categoryB->id}")
            ->assertNotFound();
    }

    public function test_user_show_returns_404_for_inactive_category(): void
    {
        $this->categoryA->update(['is_active' => 0]);

        $this->actingAs($this->userA, 'user-api')
            ->withHeader('X-Tenant-ID', (string) $this->categoryA->tenant_id)
            ->getJson("/api/user/v1/category/categories/{$this->categoryA->id}")
            ->assertNotFound();
    }

    // ─── Admin Surface (unscoped — can see cross-tenant) ──────────────────

    public function test_admin_show_can_read_any_tenant_category(): void
    {
        $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson("/api/admin/v1/category/categories/{$this->categoryA->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $this->categoryA->id);

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson("/api/admin/v1/category/categories/{$this->categoryB->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $this->categoryB->id);
    }

    public function test_admin_toggle_active_is_unscoped(): void
    {
        $this->actingAs($this->platformAdmin, 'admin-api')
            ->patchJson("/api/admin/v1/category/categories/{$this->categoryB->id}/toggle-is-active")
            ->assertOk();

        $this->assertDatabaseHas('categories', [
            'id' => $this->categoryB->id,
            'is_active' => 0,
        ]);
    }

    // ─── Helpers ─────────────────────────────────────────────────────────

    private function createCategory(int $tenantId, string $name, ?int $parentId = null): Category
    {
        $category = Category::create([
            'tenant_id' => $tenantId,
            'parent_id' => $parentId,
            'sort_order' => 0,
            'is_active' => 1,
        ]);

        CategoryTranslation::create([
            'category_id' => $category->id,
            'locale' => 'en',
            'name' => $name,
            'slug' => \Str::slug($name).'-'.$category->id,
            'description' => "{$name} description",
        ]);

        return $category;
    }
}
