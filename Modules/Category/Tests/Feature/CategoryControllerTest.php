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
use Tests\TestCase;

/**
 * REQ-033-002 — Cross-tenant parent_id rejection on Admin create/update.
 * REQ-033-006 — Admin and Tenant CRUD coverage.
 *
 * Verifies that Admin cannot set parent_id to a category from another tenant,
 * and basic CRUD flows produce correct status codes.
 */
class CategoryControllerTest extends TestCase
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
            'code' => 'CTRL_A',
            'email' => 'ctrl-a@example.test',
            'phone' => '+5000000001',
            'is_active' => 1,
        ]);

        $this->tenantB = Tenant::create([
            'code' => 'CTRL_B',
            'email' => 'ctrl-b@example.test',
            'phone' => '+5000000002',
            'is_active' => 1,
        ]);

        $this->platformAdmin = Admin::create([
            'name' => 'Platform Admin',
            'username' => 'ctrl_platform_admin',
            'email' => 'ctrl.platform@example.test',
            'phone' => '5100000001',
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
            'username' => 'ctrl_tenant_a',
            'email' => 'ctrl.tenant.a@example.test',
            'phone' => '+5200000001',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
        ]);
    }

    // ─── Admin CRUD ─────────────────────────────────────────────────────

    public function test_admin_store_creates_category(): void
    {
        $response = $this->actingAs($this->platformAdmin, 'admin-api')
            ->postJson('/api/admin/v1/category/categories', [
                'tenant_id' => $this->tenantA->id,
                'en' => ['name' => 'Electronics', 'slug' => 'electronics'],
                'ar' => ['name' => 'إلكترونيات', 'slug' => 'electronics-ar'],
                'is_active' => 1,
            ]);

        // handleStore() answers 201 with a message only — there is no `data`
        // envelope to read an id from.
        $response->assertCreated();
        $this->assertDatabaseHas('categories', ['tenant_id' => $this->tenantA->id]);
    }

    public function test_admin_show_returns_category(): void
    {
        $category = $this->createCategory($this->tenantA->id, 'Electronics');

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson("/api/admin/v1/category/categories/{$category->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $category->id);
    }

    public function test_admin_update_updates_category(): void
    {
        $category = $this->createCategory($this->tenantA->id, 'Old Name');

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->putJson("/api/admin/v1/category/categories/{$category->id}", [
                'en' => ['name' => 'New Name', 'slug' => 'new-name-'.$category->id],
                'ar' => ['name' => 'اسم جديد', 'slug' => 'new-name-ar-'.$category->id],
                'is_active' => 1,
            ])
            ->assertOk()
            ->assertJsonPath('message', __('category::app.categories.updated-successfully'));
    }

    public function test_admin_destroy_deletes_category(): void
    {
        $category = $this->createCategory($this->tenantA->id, 'To Delete');

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->deleteJson("/api/admin/v1/category/categories/{$category->id}")
            ->assertOk();

        $this->assertDatabaseMissing('categories', ['id' => $category->id]);
    }

    public function test_admin_index_lists_categories(): void
    {
        $this->createCategory($this->tenantA->id, 'Cat 1');
        $this->createCategory($this->tenantA->id, 'Cat 2');

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/category/categories')
            ->assertOk()
            ->assertJsonStructure(['data' => ['data', 'pagination']]);
    }

    public function test_admin_dropdown_lists_only_active_categories(): void
    {
        $active = $this->createCategory($this->tenantA->id, 'Active category');
        $inactive = $this->createCategory($this->tenantA->id, 'Inactive category');
        $inactive->update(['is_active' => 0]);

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/category/categories/list-dropdown?per_page=100')
            ->assertOk()
            ->assertJsonPath('data.data.0.id', $active->id)
            ->assertJsonMissing(['id' => $inactive->id]);
    }

    public function test_admin_store_requires_authentication(): void
    {
        $this->postJson('/api/admin/v1/category/categories', [
            'tenant_id' => $this->tenantA->id,
            'en' => ['name' => 'X', 'slug' => 'x'],
            'ar' => ['name' => 'X', 'slug' => 'x'],
            'is_active' => 1,
        ])->assertUnauthorized();
    }

    public function test_admin_store_validates_required_fields(): void
    {
        $this->actingAs($this->platformAdmin, 'admin-api')
            ->postJson('/api/admin/v1/category/categories', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['tenant_id']);
    }

    // ─── Cross-Tenant parent_id (REQ-033-002) ───────────────────────────

    public function test_admin_store_rejects_cross_tenant_parent_id(): void
    {
        $parentA = $this->createCategory($this->tenantA->id, 'Parent A');

        // Attempt to create a category in tenantB with a parent from tenantA
        $this->actingAs($this->platformAdmin, 'admin-api')
            ->postJson('/api/admin/v1/category/categories', [
                'tenant_id' => $this->tenantB->id,
                'parent_id' => $parentA->id,
                'en' => ['name' => 'Child', 'slug' => 'child-'.$parentA->id],
                'ar' => ['name' => 'طفل', 'slug' => 'child-ar-'.$parentA->id],
                'is_active' => 1,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['parent_id']);
    }

    public function test_admin_update_rejects_cross_tenant_parent_id(): void
    {
        $categoryB = $this->createCategory($this->tenantB->id, 'Cat B');
        $parentA = $this->createCategory($this->tenantA->id, 'Parent A');

        // Attempt to move a tenantB category under a tenantA parent
        $this->actingAs($this->platformAdmin, 'admin-api')
            ->putJson("/api/admin/v1/category/categories/{$categoryB->id}", [
                'parent_id' => $parentA->id,
                'en' => ['name' => 'Cat B Updated', 'slug' => 'cat-b-upd-'.$categoryB->id],
                'ar' => ['name' => 'محدث', 'slug' => 'cat-b-upd-ar-'.$categoryB->id],
                'is_active' => 1,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['parent_id']);
    }

    public function test_admin_update_rejects_self_parenting(): void
    {
        $category = $this->createCategory($this->tenantA->id, 'Self Parent');

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->putJson("/api/admin/v1/category/categories/{$category->id}", [
                'parent_id' => $category->id,
                'en' => ['name' => 'Self Parent Updated', 'slug' => 'self-parent-upd-'.$category->id],
                'ar' => ['name' => 'محدث', 'slug' => 'self-parent-upd-ar-'.$category->id],
                'is_active' => 1,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['parent_id']);
    }

    public function test_admin_update_rejects_parent_cycle_through_descendant(): void
    {
        // A ← B (B's parent is A). Moving A under B would close A → B → A.
        $parent = $this->createCategory($this->tenantA->id, 'Cycle Parent');
        $child = $this->createCategory($this->tenantA->id, 'Cycle Child', $parent->id);

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->putJson("/api/admin/v1/category/categories/{$parent->id}", [
                'parent_id' => $child->id,
                'en' => ['name' => 'Cycle Parent Updated', 'slug' => 'cycle-parent-upd-'.$parent->id],
                'ar' => ['name' => 'محدث', 'slug' => 'cycle-parent-upd-ar-'.$parent->id],
                'is_active' => 1,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['parent_id']);

        // The rejected move must not have persisted.
        $this->assertDatabaseHas('categories', ['id' => $parent->id, 'parent_id' => null]);
    }

    public function test_admin_update_accepts_parent_chain_move_without_cycle(): void
    {
        $root = $this->createCategory($this->tenantA->id, 'Chain Root');
        $mid = $this->createCategory($this->tenantA->id, 'Chain Mid', $root->id);
        $otherRoot = $this->createCategory($this->tenantA->id, 'Other Root');

        // Moving `mid` under a sibling root does not close a cycle.
        $this->actingAs($this->platformAdmin, 'admin-api')
            ->putJson("/api/admin/v1/category/categories/{$mid->id}", [
                'parent_id' => $otherRoot->id,
                'en' => ['name' => 'Chain Mid Moved', 'slug' => 'chain-mid-moved-'.$mid->id],
                'ar' => ['name' => 'محدث', 'slug' => 'chain-mid-moved-ar-'.$mid->id],
                'is_active' => 1,
            ])
            ->assertOk();

        $this->assertDatabaseHas('categories', ['id' => $mid->id, 'parent_id' => $otherRoot->id]);
    }

    public function test_admin_store_accepts_same_tenant_parent_id(): void
    {
        $parentA = $this->createCategory($this->tenantA->id, 'Parent A');

        $this->actingAs($this->platformAdmin, 'admin-api')
            ->postJson('/api/admin/v1/category/categories', [
                'tenant_id' => $this->tenantA->id,
                'parent_id' => $parentA->id,
                'en' => ['name' => 'Child A', 'slug' => 'child-a-'.$parentA->id],
                'ar' => ['name' => 'طفل', 'slug' => 'child-a-ar-'.$parentA->id],
                'is_active' => 1,
            ])
            ->assertCreated();
    }

    // ─── Tenant CRUD ────────────────────────────────────────────────────

    public function test_tenant_store_creates_category_for_own_tenant(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/category/categories', [
                'en' => ['name' => 'Local Cat'],
                'ar' => ['name' => 'محلي'],
                'is_active' => 1,
            ])
            ->assertCreated();

        $this->assertDatabaseHas('categories', [
            'tenant_id' => $this->tenantA->id,
        ]);
        $this->assertDatabaseHas('category_translations', [
            'name' => 'Local Cat',
            'locale' => 'en',
            'slug' => 'local-cat',
        ]);
    }

    public function test_tenant_store_ignores_body_tenant_id(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/category/categories', [
                'tenant_id' => $this->tenantB->id, // should be ignored
                'en' => ['name' => 'Ignored Tenant', 'slug' => 'ignored-tenant'],
                'ar' => ['name' => 'متجاهل', 'slug' => 'ignored-tenant-ar'],
                'is_active' => 1,
            ])
            ->assertCreated();

        // Category should belong to tenantA (the admin's tenant), not tenantB
        $this->assertDatabaseMissing('categories', [
            'tenant_id' => $this->tenantB->id,
        ]);
        $this->assertDatabaseHas('categories', [
            'tenant_id' => $this->tenantA->id,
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
