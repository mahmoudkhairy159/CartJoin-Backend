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
 * REQ-033-003 — Nesting depth enforcement (max 5 levels).
 * REQ-033-006 — Tree endpoint coverage across surfaces.
 *
 * Root = level 1, deepest leaf = level 5.
 * On create: parent_depth + 1 > 5 → reject.
 * On update/move: parent_depth + 1 + subtree_depth > 5 → reject.
 */
class CategoryTreeTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Admin $platformAdmin;

    private const MAX_DEPTH = 5;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'code' => 'TREE_T',
            'email' => 'tree@example.test',
            'phone' => '+6000000001',
            'is_active' => 1,
        ]);

        $this->platformAdmin = Admin::create([
            'name' => 'Platform Admin',
            'username' => 'tree_platform_admin',
            'email' => 'tree.platform@example.test',
            'phone' => '6100000001',
            'password' => 'Sup3rSecret!1',
            'role_id' => Role::create(['permission_type' => Role::PERMISSION_TYPE_ALL])->id,
            'is_active' => 1,
        ]);
    }

    // ─── Depth Enforcement — Create ──────────────────────────────────────

    public function test_create_root_category_succeeds(): void
    {
        $this->actingAs($this->platformAdmin, 'admin-api')
            ->postJson('/api/admin/v1/category/categories', $this->createPayload($this->tenant->id))
            ->assertCreated();
    }

    public function test_create_level_5_category_succeeds(): void
    {
        // Build a 4-level chain: L1 → L2 → L3 → L4
        $chain = [];
        for ($i = 1; $i <= 4; $i++) {
            $chain[$i] = $this->createCategory(
                $this->tenant->id,
                "Level {$i}",
                $chain[$i - 1]->id ?? null
            );
        }

        // Creating at level 5 (child of L4) should succeed
        $this->actingAs($this->platformAdmin, 'admin-api')
            ->postJson('/api/admin/v1/category/categories', $this->createPayload(
                $this->tenant->id,
                'Level 5',
                $chain[4]->id
            ))
            ->assertCreated();
    }

    public function test_create_level_6_category_is_rejected(): void
    {
        // Build a full 5-level chain: L1 → L2 → L3 → L4 → L5
        $chain = [];
        for ($i = 1; $i <= 5; $i++) {
            $chain[$i] = $this->createCategory(
                $this->tenant->id,
                "Level {$i}",
                $chain[$i - 1]->id ?? null
            );
        }

        // Creating at level 6 (child of L5) should be rejected with 422
        $this->actingAs($this->platformAdmin, 'admin-api')
            ->postJson('/api/admin/v1/category/categories', $this->createPayload(
                $this->tenant->id,
                'Level 6',
                $chain[5]->id
            ))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['parent_id']);
    }

    // ─── Depth Enforcement — Update/Move ─────────────────────────────────

    public function test_move_to_level_5_succeeds(): void
    {
        // L1 -> L2 -> L3 (child of L3 is a standalone root)
        $l1 = $this->createCategory($this->tenant->id, 'L1');
        $l2 = $this->createCategory($this->tenant->id, 'L2', $l1->id);
        $l3 = $this->createCategory($this->tenant->id, 'L3', $l2->id);
        $standalone = $this->createCategory($this->tenant->id, 'Standalone');

        // Move standalone under L3 → level 4, should succeed
        $this->actingAs($this->platformAdmin, 'admin-api')
            ->putJson("/api/admin/v1/category/categories/{$standalone->id}", $this->updatePayload(
                $standalone->id,
                'Standalone Moved',
                $l3->id
            ))
            ->assertOk();
    }

    public function test_move_subtree_that_would_exceed_depth_is_rejected(): void
    {
        // L1 -> L2 -> L3 (L2 already has a child)
        $l1 = $this->createCategory($this->tenant->id, 'L1');
        $l2 = $this->createCategory($this->tenant->id, 'L2', $l1->id);
        $l3 = $this->createCategory($this->tenant->id, 'L3', $l2->id);

        // Build a separate subtree with 3 levels of depth
        $subA = $this->createCategory($this->tenant->id, 'SubA');
        $subB = $this->createCategory($this->tenant->id, 'SubB', $subA->id);
        $subC = $this->createCategory($this->tenant->id, 'SubC', $subB->id);
        // subA has subtree depth = 2 (SubB -> SubC)

        // Moving subA under L3 would place it at level 4,
        // with SubB at level 5 and SubC at level 6 → exceeds limit
        $this->actingAs($this->platformAdmin, 'admin-api')
            ->putJson("/api/admin/v1/category/categories/{$subA->id}", $this->updatePayload(
                $subA->id,
                'SubA Moved',
                $l3->id
            ))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['parent_id']);
    }

    public function test_move_to_root_always_succeeds(): void
    {
        $l1 = $this->createCategory($this->tenant->id, 'L1');
        $l2 = $this->createCategory($this->tenant->id, 'L2', $l1->id);
        $l3 = $this->createCategory($this->tenant->id, 'L3', $l2->id);
        $l4 = $this->createCategory($this->tenant->id, 'L4', $l3->id);
        $l5 = $this->createCategory($this->tenant->id, 'L5', $l4->id);

        // Move a deep node to root → always allowed
        $this->actingAs($this->platformAdmin, 'admin-api')
            ->putJson("/api/admin/v1/category/categories/{$l5->id}", $this->updatePayload(
                $l5->id,
                'L5 Moved',
                null // root
            ))
            ->assertOk();
    }

    // ─── Tree Endpoint ───────────────────────────────────────────────────

    public function test_reference_query_category_trees_validate_pagination_after_parent_scope(): void
    {
        $url = '/api/user/v1/category/categories';
        $this->withHeader('X-Tenant-ID', (string) $this->tenant->id);
        $this->getJson($url.'?search[]=x&parent_id=abc&page=0')->assertUnprocessable()
            ->assertJsonValidationErrors(['search', 'parentId', 'page']);
        $this->getJson($url.'/tree?parent_id=999999&page=0')->assertNotFound();
        $this->getJson($url.'/tree?parentId[]=1&perPage=0')->assertUnprocessable()
            ->assertJsonValidationErrors(['parent_id', 'per_page']);
        $this->getJson($url.'/tree?parent_id=0&perPage=2')->assertOk()->assertJsonPath('data.pagination.per_page', 2);
        $this->actingAs($this->platformAdmin, 'admin-api');
        $url = '/api/admin/v1/category/categories';
        $this->getJson($url.'/tree?tenant_id='.$this->tenant->id.'&per_page=0&parent_id[]=1')->assertUnprocessable()
            ->assertJsonValidationErrors(['parent_id', 'per_page']);
        $this->getJson($url.'/list-dropdown?excludeSubtreeId[]=1&perPage=0')->assertUnprocessable()
            ->assertJsonValidationErrors(['excludeSubtreeId', 'per_page']);
    }

    public function test_admin_tree_requires_an_existing_tenant(): void
    {
        $url = '/api/admin/v1/category/categories/tree';
        $this->getJson($url)->assertUnauthorized();
        $this->actingAs($this->platformAdmin, 'admin-api')->getJson($url)
            ->assertUnprocessable()->assertJsonValidationErrors('tenant_id');
        $this->getJson($url.'?tenant_id=999999')->assertUnprocessable()->assertJsonValidationErrors('tenant_id');
    }

    public function test_admin_tree_pages_each_level_and_reports_child_counts(): void
    {
        $l1 = $this->createCategory($this->tenant->id, 'Root 1');
        $child = $this->createCategory($this->tenant->id, 'Child 1', $l1->id);

        $response = $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson("/api/admin/v1/category/categories/tree?tenant_id={$this->tenant->id}&per_page=1")
            ->assertOk();

        $response->assertJsonPath('data.pagination.mode', 'offset')
            ->assertJsonPath('data.pagination.per_page', 1)
            ->assertJsonPath('data.data.0.id', $l1->id)
            ->assertJsonPath('data.data.0.children_count', 1);

        $this->getJson("/api/admin/v1/category/categories/tree?tenant_id={$this->tenant->id}&parent_id={$l1->id}")
            ->assertOk()
            ->assertJsonPath('data.data.0.id', $child->id);
    }

    public function test_tenant_tree_scoped_to_own_tenant(): void
    {
        // Create another tenant to ensure isolation
        $otherTenant = Tenant::create([
            'code' => 'TREE_OTHER',
            'email' => 'tree-other@example.test',
            'phone' => '+6000000002',
            'is_active' => 1,
        ]);

        $otherRoot = $this->createCategory($otherTenant->id, 'Other Root');

        $l1 = $this->createCategory($this->tenant->id, 'My Root');

        // We need a tenant admin to hit the tenant tree endpoint
        $tenantAdmin = TenantAdmin::create([
            'tenant_id' => $this->tenant->id,
            'role_id' => TenantRole::create([
                'tenant_id' => $this->tenant->id,
                'permission_type' => TenantRole::PERMISSION_TYPE_ALL,
            ])->id,
            'name' => 'Tree Tenant Admin',
            'username' => 'tree_tenant_a',
            'email' => 'tree.tenant.a@example.test',
            'phone' => '+6200000001',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
        ]);

        $response = $this->actingAs($tenantAdmin, 'tenant-api')
            ->getJson('/api/tenant/v1/category/categories/tree')
            ->assertOk();

        $ids = collect($response->json('data.data'))->pluck('id')->all();
        $this->assertContains($l1->id, $ids);
        $this->assertNotContains($otherRoot->id, $ids);
        $this->getJson("/api/tenant/v1/category/categories/tree?parent_id={$otherRoot->id}")->assertNotFound();
        $this->getJson("/api/tenant/v1/category/categories/tree?parent_id={$otherRoot->id}&page=0")->assertNotFound();
        $this->getJson("/api/tenant/v1/category/categories/tree?parent_id={$l1->id}&page=0")->assertUnprocessable()
            ->assertJsonValidationErrors('page');
    }

    // ─── Helpers ─────────────────────────────────────────────────────────

    private function createPayload(int $tenantId, string $name = 'Test Cat', ?int $parentId = null): array
    {
        $slug = \Str::slug($name);

        return [
            'tenant_id' => $tenantId,
            'parent_id' => $parentId,
            'en' => ['name' => $name, 'slug' => $slug],
            'ar' => ['name' => $name, 'slug' => $slug.'-ar'],
            'is_active' => 1,
        ];
    }

    private function updatePayload(int $categoryId, string $name, ?int $parentId = null): array
    {
        $slug = \Str::slug($name).'-'.$categoryId;

        return [
            'parent_id' => $parentId,
            'en' => ['name' => $name, 'slug' => $slug],
            'ar' => ['name' => $name, 'slug' => $slug.'-ar'],
            'is_active' => 1,
        ];
    }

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
