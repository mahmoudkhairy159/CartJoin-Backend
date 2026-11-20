<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Tests\TestCase;

/**
 * REQ-028-002 (CRITICAL) / US2 — Tenant-guard role list/dropdown/show must only
 * return the acting tenant's roles; a foreign-tenant role returns 404 on show.
 *
 * REQ-028-003 (CRITICAL) / US2 — assigning a foreign-tenant role_id (store/
 * update) is rejected with a 422 validation error, not silently accepted.
 *
 * Constitution Principle I (Tenant Isolation): before this audit the
 * `tenant_id` merged into the request was never consumed by TenantRoleFilter,
 * so every tenant could browse every other tenant's role catalog; `show` had
 * no ownership check; and `role_id` was validated platform-wide. These tests
 * pin the closed isolation.
 *
 * Admin-guard coverage also pins tenant scoping and the lean resource contract
 * for the unpaged role-picker endpoint.
 */
class TenantRoleControllerTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private TenantRole $roleA;

    private TenantRole $roleB;

    private TenantAdmin $adminA;

    private Admin $platformAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantA = Tenant::create([
            'code' => 'TENANT_A',
            'email' => 'a@example.test',
            'phone' => '+1000000001',
            'is_active' => 1,
        ]);
        $this->tenantB = Tenant::create([
            'code' => 'TENANT_B',
            'email' => 'b@example.test',
            'phone' => '+1000000002',
            'is_active' => 1,
        ]);

        // Each tenant has its own role (post-REQ-028-001 partitioning).
        $this->roleA = $this->createRole($this->tenantA, 'Manager A');
        $this->roleB = $this->createRole($this->tenantB, 'Manager B');

        $this->adminA = TenantAdmin::create([
            'tenant_id' => $this->tenantA->id,
            'role_id' => $this->roleA->id,
            'name' => 'Tenant A Admin',
            'username' => 'tenant_a_admin',
            'email' => 'admin.a@example.test',
            'phone' => '+2000000001',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
        ]);

        $platformRole = Role::create([
            'permission_type' => 'all',
            'permissions' => null,
        ]);
        $this->platformAdmin = Admin::create([
            'name' => 'Platform Tenant Role Operator',
            'username' => 'platform_tenant_role_operator',
            'email' => 'platform.tenant-roles@example.test',
            'phone' => '+2000000901',
            'password' => 'Sup3rSecret!1',
            'role_id' => $platformRole->id,
            'is_active' => 1,
        ]);

        // See TenantAdminControllerTest::setUp() — tenancy enforcement is
        // opt-in per test file, and without it the tenant-api cases below are
        // meaningless (positives 404, isolation negatives pass vacuously).
        config(['tenancy.enabled' => true]);
    }

    /**
     * 200 — index returns only the acting tenant's roles (Scenario 1.1).
     */
    public function test_tenant_index_returns_only_own_roles(): void
    {
        $response = $this->actingAs($this->adminA, 'tenant-api')
            ->getJson('/api/tenant/v1/tenant-roles');

        $response->assertOk();
        // Paginated collections nest as `data.data` + `data.pagination`; reading
        // `data` alone yields the wrapper, so every id plucks to null.
        $ids = collect($response->json('data.data'))->pluck('id')->all();
        $this->assertContains($this->roleA->id, $ids, 'Own role should be visible');
        $this->assertNotContains($this->roleB->id, $ids, 'Foreign-tenant role must not appear');
    }

    /**
     * 200 — dropdown is scoped to the acting tenant.
     */
    public function test_tenant_dropdown_returns_only_own_roles(): void
    {
        $response = $this->actingAs($this->adminA, 'tenant-api')
            ->getJson('/api/tenant/v1/tenant-roles/list-dropdown');

        $response->assertOk();
        // Same `data.data` nesting as the paginated index. Reading `data` here
        // made the isolation assertion pass vacuously — every plucked id was
        // null, so of course the foreign role was "absent". Assert the positive
        // case too, so the test can actually fail.
        $ids = collect($response->json('data.data'))->pluck('id')->all();
        $this->assertContains($this->roleA->id, $ids, 'Own role should be visible in dropdown');
        $this->assertNotContains($this->roleB->id, $ids, 'Foreign-tenant role must not appear in dropdown');
    }

    public function test_admin_role_options_are_tenant_scoped_and_paginated(): void
    {
        $response = $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/tenant-roles/all?tenantId='.$this->tenantA->id);

        $response->assertOk()->assertJsonPath('data.pagination.total', 1);
        $rows = $response->json('data.data');
        $ids = collect($rows)->pluck('id')->all();

        $this->assertSame([$this->roleA->id], $ids);
        $this->assertEqualsCanonicalizing([
            'id',
            'name',
            'description',
            'permission_type',
            'admins_count',
        ], array_keys($rows[0]));
        $this->assertArrayNotHasKey('created_at', $rows[0]);
        $this->assertArrayNotHasKey('updated_at', $rows[0]);
        $this->assertArrayNotHasKey('translations', $rows[0]);
    }

    /**
     * 404 — show on a foreign-tenant role returns 404, never 403 (Scenario 1.2).
     */
    public function test_tenant_show_on_foreign_role_returns_404(): void
    {
        $response = $this->actingAs($this->adminA, 'tenant-api')
            ->getJson('/api/tenant/v1/tenant-roles/'.$this->roleB->id);

        $response->assertNotFound();
        $response->assertJsonPath('statusCode', 404);
    }

    /**
     * 200 — show on the acting tenant's own role succeeds.
     */
    public function test_tenant_show_on_own_role_succeeds(): void
    {
        $response = $this->actingAs($this->adminA, 'tenant-api')
            ->getJson('/api/tenant/v1/tenant-roles/'.$this->roleA->id);

        $response->assertOk();
        $response->assertJsonPath('data.id', $this->roleA->id);
    }

    /**
     * 422 — creating a TenantAdmin with a foreign-tenant role_id is rejected
     * (Scenario 1.3 / REQ-028-003).
     */
    public function test_store_rejects_foreign_tenant_role_id(): void
    {
        $response = $this->actingAs($this->adminA, 'tenant-api')
            ->postJson('/api/tenant/v1/tenant-admins', [
                'role_id' => $this->roleB->id, // foreign tenant's role
                'name' => 'New Staff',
                'email' => 'newstaff@example.test',
                'phone' => '+2000000099',
                'password' => 'Sup3rSecret!1',
                'password_confirmation' => 'Sup3rSecret!1',
            ]);

        $response->assertStatus(422);
        $response->assertJsonPath('statusCode', 422);
        $response->assertJsonValidationErrors(['role_id']);
    }

    /**
     * 201 — creating a TenantAdmin with the acting tenant's own role succeeds.
     */
    public function test_store_accepts_own_tenant_role_id(): void
    {
        $response = $this->actingAs($this->adminA, 'tenant-api')
            ->postJson('/api/tenant/v1/tenant-admins', [
                'role_id' => $this->roleA->id,
                'name' => 'New Staff',
                'email' => 'newstaff@example.test',
                'phone' => '+2000000099',
                'password' => 'Sup3rSecret!1',
                'password_confirmation' => 'Sup3rSecret!1',
            ]);

        $response->assertStatus(201);
    }

    /**
     * 401 — unauthenticated request is rejected by auth:tenant-api.
     */
    public function test_unauthenticated_request_is_rejected(): void
    {
        $this->getJson('/api/tenant/v1/tenant-roles')->assertUnauthorized();
    }

    private function createRole(Tenant $tenant, string $name): TenantRole
    {
        $role = TenantRole::create([
            'tenant_id' => $tenant->id,
            'permission_type' => 'all',
            'permissions' => null,
        ]);
        $role->translateOrNew('en')->name = $name;
        $role->save();

        return $role->fresh();
    }
}
