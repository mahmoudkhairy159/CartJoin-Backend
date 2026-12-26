<?php

declare(strict_types=1);

namespace Modules\User\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Models\User;
use Tests\TestCase;

/**
 * REQ-029-004 — baseline feature-test coverage for the User module across the
 * admin, tenant, and self-service (user-api) surfaces.
 *
 * Constitution Principle VII (Observability and Testability): the module had
 * zero test coverage before this audit. Pins the canonical auth/permission/
 * validation/CRUD envelopes and the already-excellent tenant-scoping behavior
 * (cross-tenant access → 404, never 403) so a future refactor cannot silently
 * regress them.
 *
 * NOTE: per human direction, this test file is WRITTEN but NOT EXECUTED as part
 * of the 029 audit (the suite is registered in phpunit.xml for a later human
 * run). The assertions below describe the intended, already-working contract.
 */
class UserControllerTest extends TestCase
{
    use RefreshDatabase;

    private Admin $superAdmin;

    private Tenant $tenantA;

    private Tenant $tenantB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = $this->superAdmin();

        $this->tenantA = $this->createTenant('Tenant A', '+2010000001', 'tenant-a@example.test');
        $this->tenantB = $this->createTenant('Tenant B', '+2010000002', 'tenant-b@example.test');
        $this->withHeader('X-Tenant-ID', (string) $this->tenantA->id);
    }

    // ------------------------------------------------------------------
    // Admin surface — auth / permission / validation
    // ------------------------------------------------------------------

    public function test_admin_index_unauthenticated_is_rejected(): void
    {
        $this->getJson('/api/admin/v1/users')->assertUnauthorized();
    }

    public function test_admin_without_permission_is_forbidden(): void
    {
        $denied = $this->deniedAdmin();

        $response = $this->actingAs($denied, 'admin-api')->getJson('/api/admin/v1/users');

        $response->assertForbidden();
        $response->assertJsonPath('statusCode', 403);
    }

    public function test_admin_store_validation_failure_returns_422(): void
    {
        $response = $this->actingAs($this->superAdmin, 'admin-api')
            ->postJson('/api/admin/v1/users', [
                // missing required name, phone, password, is_active, blocked, tenant_id
                'email' => 'not-a-valid-phone',
            ]);

        $response->assertStatus(422);
        $response->assertJsonPath('statusCode', 422);
    }

    // ------------------------------------------------------------------
    // Admin surface — CRUD success paths
    // ------------------------------------------------------------------

    public function test_admin_store_creates_user_and_returns_201(): void
    {
        $response = $this->actingAs($this->superAdmin, 'admin-api')
            ->postJson('/api/admin/v1/users', [
                'name' => 'New Admin-Created User',
                'username' => 'admin_created_user',
                'email' => 'admin-created@example.test',
                'phone' => '+2011000001',
                'password' => 'Secret-1!',
                'password_confirmation' => 'Secret-1!',
                'is_active' => 1,
                'blocked' => 0,
                'tenant_id' => $this->tenantA->id,
            ]);

        $response->assertStatus(201);
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('statusCode', 201);
        $this->assertDatabaseHas('users', [
            'username' => 'admin_created_user',
            'tenant_id' => $this->tenantA->id,
        ]);
    }

    public function test_admin_index_and_show_succeed_with_200(): void
    {
        $user = $this->createUser('admin_listed', '+2011000002', 'admin-listed@example.test', $this->tenantA);

        $list = $this->actingAs($this->superAdmin, 'admin-api')->getJson('/api/admin/v1/users');
        $list->assertOk();
        $list->assertJsonPath('success', true);

        $show = $this->actingAs($this->superAdmin, 'admin-api')->getJson('/api/admin/v1/users/'.$user->id);
        $show->assertOk();
        $show->assertJsonPath('data.id', $user->id);
    }

    public function test_admin_show_on_missing_id_returns_404(): void
    {
        $response = $this->actingAs($this->superAdmin, 'admin-api')
            ->getJson('/api/admin/v1/users/999999');

        $response->assertNotFound();
        $response->assertJsonPath('statusCode', 404);
    }

    // ------------------------------------------------------------------
    // Tenant surface — owner-scoped, cross-tenant → 404 (Principle I)
    // ------------------------------------------------------------------

    public function test_tenant_index_unauthenticated_is_rejected(): void
    {
        $this->getJson('/api/tenant/v1/users')->assertUnauthorized();
    }

    public function test_tenant_user_list_rejects_a_foreign_store_before_filter_validation(): void
    {
        $this->actingAs($this->tenantAdminFor($this->tenantA), 'tenant-api');
        $path = '/api/tenant/v1/users/tenant/';
        $this->getJson($path.$this->tenantB->id.'?search[]=invalid')->assertNotFound();
        $this->getJson($path.$this->tenantA->id.'?search[]=invalid')->assertUnprocessable();
        $this->getJson($path.$this->tenantA->id)->assertOk();
    }

    public function test_tenant_show_on_own_user_returns_200(): void
    {
        $tenantAdmin = $this->tenantAdminFor($this->tenantA);
        $own = $this->createUser('own_user', '+2011000003', 'own@example.test', $this->tenantA);

        $response = $this->actingAs($tenantAdmin, 'tenant-api')->getJson('/api/tenant/v1/users/'.$own->id);

        $response->assertOk();
        $response->assertJsonPath('data.id', $own->id);
    }

    /**
     * Cross-tenant access to another tenant's user returns 404, never 403 —
     * the central tenant-isolation invariant (Constitution Principle I).
     */
    public function test_tenant_show_on_other_tenants_user_returns_404(): void
    {
        $tenantAdminA = $this->tenantAdminFor($this->tenantA);
        $tenantBUser = $this->createUser('tenant_b_user', '+2011000004', 'b@example.test', $this->tenantB);

        $response = $this->actingAs($tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/users/'.$tenantBUser->id);

        $response->assertNotFound();
        $response->assertJsonPath('statusCode', 404);
    }

    public function test_tenant_store_creates_user_in_own_tenant(): void
    {
        $tenantAdminA = $this->tenantAdminFor($this->tenantA);

        $response = $this->actingAs($tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/users', [
                'name' => 'Tenant-Created User',
                'username' => 'tenant_created_user',
                'email' => 'tenant-created@example.test',
                'phone' => '+2011000005',
                'is_active' => 1,
                'blocked' => 0,
            ]);

        $response->assertStatus(201);
        // tenant_id resolved from guard context, never the body.
        $this->assertDatabaseHas('users', [
            'username' => 'tenant_created_user',
            'tenant_id' => $this->tenantA->id,
        ]);
    }

    // ------------------------------------------------------------------
    // Self-service surface (user-api) — /me
    // ------------------------------------------------------------------

    public function test_user_me_unauthenticated_is_rejected(): void
    {
        $this->getJson('/api/user/v1/me/get')->assertUnauthorized();
    }

    public function test_user_me_get_returns_own_profile(): void
    {
        $user = $this->createUser('self_user', '+2011000006', 'self@example.test', $this->tenantA);

        $response = $this->actingAs($user, 'user-api')->getJson('/api/user/v1/me/get');

        $response->assertOk();
        $response->assertJsonPath('data.id', $user->id);
    }

    public function test_user_me_update_updates_own_profile(): void
    {
        $user = $this->createUser('self_update', '+2011000007', 'self-update@example.test', $this->tenantA);

        $response = $this->actingAs($user, 'user-api')->postJson('/api/user/v1/me/update', [
            'name' => 'Updated Self Name',
            'phone' => '+2011000008',
        ]);

        $response->assertOk();
        $this->assertSame('Updated Self Name', $user->fresh()->name);
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function createTenant(string $name, string $phone, string $email): Tenant
    {
        return Tenant::create([
            'name' => $name,
            'type' => 1,
            'is_active' => 1,
            'email' => $email,
            'phone' => $phone,
        ]);
    }

    private function createUser(string $username, string $phone, string $email, Tenant $tenant): User
    {
        return User::create([
            'name' => ucfirst($username),
            'username' => $username,
            'phone' => $phone,
            'email' => $email,
            'tenant_id' => $tenant->id,
            'password' => 'Secret-1!',
            'is_active' => 1,
        ]);
    }

    public function test_tenant_can_manage_local_access_but_cannot_change_global_identity(): void
    {
        $buyer = $this->createUser('shared_buyer', '+201122233344', 'shared@example.test', $this->tenantA);
        $this->actingAs($this->tenantAdminFor($this->tenantA), 'tenant-api')
            ->putJson('/api/tenant/v1/users/'.$buyer->id, ['name' => 'Merchant overwrite', 'phone' => '+201199999999', 'is_active' => 1, 'blocked' => 0])
            ->assertUnprocessable()->assertJsonValidationErrors(['name', 'phone']);
        $this->putJson('/api/tenant/v1/users/'.$buyer->id, ['is_active' => 1, 'blocked' => 1])->assertOk();
        $this->assertSame(0, (int) $buyer->fresh()->blocked);
        $this->assertDatabaseHas('tenant_customers', ['tenant_id' => $this->tenantA->id, 'user_id' => $buyer->id, 'blocked' => 1]);
    }

    public function test_tenant_delete_revokes_relationship_and_preserves_global_customer(): void
    {
        $buyer = $this->createUser('preserved_buyer', '+201122233345', 'preserved@example.test', $this->tenantA);
        $this->actingAs($this->tenantAdminFor($this->tenantA), 'tenant-api')->deleteJson('/api/tenant/v1/users/'.$buyer->id)->assertOk();
        $this->assertDatabaseHas('users', ['id' => $buyer->id, 'deleted_by_user_at' => null]);
        $this->assertDatabaseHas('tenant_customers', ['tenant_id' => $this->tenantA->id, 'user_id' => $buyer->id, 'is_active' => 0, 'blocked' => 1]);
    }

    private function tenantAdminFor(Tenant $tenant): TenantAdmin
    {
        // Without a role the admin has no permissions at all and every
        // tenantPermission-gated route answers 403.
        $role = TenantRole::create([
            'tenant_id' => $tenant->id,
            'permission_type' => TenantRole::PERMISSION_TYPE_ALL,
        ]);

        return TenantAdmin::create([
            'tenant_id' => $tenant->id,
            'role_id' => $role->id,
            'name' => 'Tenant Admin '.$tenant->id,
            'username' => 'tenant_admin_'.$tenant->id,
            'email' => 'admin-'.$tenant->id.'@example.test',
            'phone' => '+20200'.$tenant->id.'0001',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'blocked' => 0,
        ]);
    }

    private function superAdmin(): Admin
    {
        $role = Role::create([
            'permission_type' => Role::PERMISSION_TYPE_ALL,
            'permissions' => null,
        ]);

        return Admin::create([
            'name' => 'Platform Super Admin',
            'username' => 'platform_super_admin',
            'email' => 'super@example.test',
            'phone' => '+2000000000',
            'password' => 'Secret-1!',
            'role_id' => $role->id,
            'is_active' => 1,
        ]);
    }

    private function deniedAdmin(): Admin
    {
        $restricted = Role::create([
            'permission_type' => Role::PERMISSION_TYPE_CUSTOM,
            'permissions' => [],
        ]);

        return Admin::create([
            'name' => 'No Permission Admin',
            'username' => 'no_perm_admin',
            'email' => 'noperm@example.test',
            'phone' => '+2020000000',
            'password' => 'Sup3rSecret!3',
            'role_id' => $restricted->id,
            'is_active' => 1,
        ]);
    }
}
