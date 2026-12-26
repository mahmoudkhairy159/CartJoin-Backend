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
 * REQ-028-005 (HIGH) / US4 — email/phone/username uniqueness is validated
 * per-tenant (matching the DB's composite `(tenant_id, ...)` unique
 * constraints), not globally.
 *
 * Also pins the canonical CRUD matrix (401/403/422/200/201/404) for the
 * tenant-guard TenantAdmin surface (REQ-028-010 / US7), and the cross-tenant
 * 404 behavior already correct before this audit (REQ-028-002's sibling
 * guarantee for the admin entity itself).
 *
 * Constitution Principle I (Tenant Isolation): before this audit the Form
 * Requests validated `unique:tenant_admins,email` globally while the schema
 * defined composite per-tenant uniques — legitimate new admins were
 * incorrectly rejected if their email/phone/username matched an unrelated
 * admin in a different tenant.
 *
 * Admin-guard coverage also pins the lean list payload and snake_case sorting
 * aliases used by the Platform Admin dashboard.
 */
class TenantAdminControllerTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private TenantRole $roleA;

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

        $this->roleA = $this->createRole($this->tenantA);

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
            'name' => 'Platform Tenant Admin Operator',
            'username' => 'platform_tenant_admin_operator',
            'email' => 'platform.tenant-admins@example.test',
            'phone' => '+2000000900',
            'password' => 'Sup3rSecret!1',
            'role_id' => $platformRole->id,
            'is_active' => 1,
        ]);

        // `tenancy.enabled` defaults to false, which makes InitializeCurrentTenant
        // short-circuit before it ever resolves a tenant. Every tenant-api test
        // below then runs with a null TenantContext: the positive cases 404 or
        // fail role_id correlation, and — worse — the isolation cases pass for
        // the wrong reason, because nothing resolves rather than because scoping
        // works. Opt in per-file, matching TenantBranchControllerTest; enabling
        // it globally would break ShadowModeParityTest, which asserts the
        // default is off. Admin-api tests are unaffected: the PLATFORM_ADMIN
        // surface returns before the flag is read.
        config(['tenancy.enabled' => true]);
    }

    public function test_tenant_list_pagination_is_validated_after_authentication(): void
    {
        $url = '/api/tenant/v1/tenant-admins/invitations';
        $bad = $url.'?page[]=1&per_page=0';
        $this->getJson($bad)->assertUnauthorized();
        $this->actingAs($this->adminA, 'tenant-api')->getJson($bad)
            ->assertUnprocessable()->assertJsonValidationErrors(['page', 'per_page']);
        $this->getJson($url.'?page=1&perPage=20')->assertOk()->assertJsonPath('data.meta.per_page', 20);
    }

    /**
     * REQ-028-005 / Scenario 4.1 — two different tenants may each create an
     * admin with the same email (per-tenant uniqueness allows it).
     */
    public function test_two_tenants_can_share_an_email(): void
    {
        // Tenant B already has an admin with this email.
        $roleB = $this->createRole($this->tenantB);
        TenantAdmin::create([
            'tenant_id' => $this->tenantB->id,
            'role_id' => $roleB->id,
            'name' => 'Tenant B Admin',
            'username' => 'tenant_b_shared',
            'email' => 'shared@example.test',
            'phone' => '+2000000050',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
        ]);

        // Tenant A creates an admin with the SAME email — should succeed now.
        $response = $this->actingAs($this->adminA, 'tenant-api')
            ->postJson('/api/tenant/v1/tenant-admins', [
                'role_id' => $this->roleA->id,
                'name' => 'Tenant A Shared Email',
                'email' => 'shared@example.test',
                'phone' => '+2000000060',
                'password' => 'Sup3rSecret!1',
                'password_confirmation' => 'Sup3rSecret!1',
            ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('tenant_admins', [
            'tenant_id' => $this->tenantA->id,
            'email' => 'shared@example.test',
        ]);
    }

    /**
     * REQ-028-005 / Scenario 4.2 — a duplicate email within the SAME tenant is
     * still rejected.
     */
    public function test_duplicate_email_within_same_tenant_is_rejected(): void
    {
        $response = $this->actingAs($this->adminA, 'tenant-api')
            ->postJson('/api/tenant/v1/tenant-admins', [
                'role_id' => $this->roleA->id,
                'name' => 'Duplicate Email',
                'email' => $this->adminA->email, // same tenant, same email
                'phone' => '+2000000070',
                'password' => 'Sup3rSecret!1',
                'password_confirmation' => 'Sup3rSecret!1',
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['email']);
    }

    /**
     * 401 — unauthenticated request is rejected.
     */
    public function test_unauthenticated_request_is_rejected(): void
    {
        $this->getJson('/api/tenant/v1/tenant-admins')->assertUnauthorized();
    }

    /**
     * 200 — authenticated tenant admin can list own tenant's staff.
     */
    public function test_index_returns_own_tenant_admins(): void
    {
        $response = $this->actingAs($this->adminA, 'tenant-api')
            ->getJson('/api/tenant/v1/tenant-admins');

        $response->assertOk();
        $response->assertJsonPath('success', true);
    }

    public function test_tenant_index_honors_deleted_by_user_without_changing_store(): void
    {
        $deleted = $this->adminA->replicate();
        $deleted->forceFill([
            'username' => 'deleted_local', 'email' => 'deleted@example.test', 'phone' => '+2000001234',
            'deleted_by_user_at' => now()->subMinute(),
        ])->save();
        $foreign = $deleted->replicate();
        $foreign->forceFill([
            'tenant_id' => $this->tenantB->id, 'role_id' => $this->createRole($this->tenantB)->id,
            'username' => 'deleted_foreign', 'email' => 'foreign@example.test', 'phone' => '+2000001235',
        ])->save();

        $this->actingAs($this->adminA, 'tenant-api');
        $path = '/api/tenant/v1/tenant-admins?tenantId='.$this->tenantB->id;
        $this->getJson($path.'&deletedByUser=1')->assertOk()
            ->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.id', $deleted->id);
        $this->getJson($path.'&deletedByUser=0')->assertOk()
            ->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.id', $this->adminA->id);
    }

    public function test_admin_index_returns_the_deliberate_list_field_set(): void
    {
        $deletedAt = now()->subMinute();
        $this->adminA->forceFill([
            'is_owner' => 1,
            'deleted_by_user_at' => $deletedAt,
        ])->save();

        $response = $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/tenant-admins?tenantId='.$this->tenantA->id.'&deletedByUser=1');

        $response->assertOk();
        $row = collect($response->json('data.data'))->firstWhere('id', $this->adminA->id);

        $this->assertNotNull($row);
        $this->assertEqualsCanonicalizing([
            'id',
            'tenant_id',
            'role_id',
            'name',
            'email',
            'image_url',
            'is_active',
            'blocked',
            'is_owner',
            'branch_access_restricted',
            'deleted_by_user_at',
            'created_at',
            'updated_at',
            'role',
            'tenant',
        ], array_keys($row));
        $this->assertFalse($row['branch_access_restricted']);
        $this->assertNotNull($row['deleted_by_user_at']);
        $this->assertArrayNotHasKey('username', $row);
        $this->assertArrayNotHasKey('phone', $row);
        $this->assertArrayNotHasKey('birth_date', $row);
    }

    public function test_admin_index_accepts_snake_case_sort_fallbacks(): void
    {
        $secondAdmin = TenantAdmin::create([
            'tenant_id' => $this->tenantA->id,
            'role_id' => $this->roleA->id,
            'name' => 'Second Tenant A Admin',
            'username' => 'second_tenant_a_admin',
            'email' => 'second.admin.a@example.test',
            'phone' => '+2000000090',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
        ]);

        $response = $this->actingAs($this->platformAdmin, 'admin-api')
            ->getJson('/api/admin/v1/tenant-admins?tenantId='.$this->tenantA->id.'&sort_by=id&sort_direction=asc');

        $response->assertOk();
        $ids = collect($response->json('data.data'))->pluck('id')->all();

        $this->assertSame([$this->adminA->id, $secondAdmin->id], $ids);
    }

    /**
     * 422 — store validation failure (missing required fields).
     */
    public function test_store_validation_failure_returns_422(): void
    {
        $response = $this->actingAs($this->adminA, 'tenant-api')
            ->postJson('/api/tenant/v1/tenant-admins', [
                // missing role_id, name, email, phone, password
            ]);

        $response->assertStatus(422);
        $response->assertJsonPath('statusCode', 422);
    }

    /**
     * 404 — operating on another tenant's admin returns 404, never 403
     * (cross-tenant existence cannot be enumerated — Principle I).
     */
    public function test_show_on_foreign_tenant_admin_returns_404(): void
    {
        $roleB = $this->createRole($this->tenantB);
        $tenantBAdmin = TenantAdmin::create([
            'tenant_id' => $this->tenantB->id,
            'role_id' => $roleB->id,
            'name' => 'Tenant B Admin',
            'username' => 'tenant_b_admin',
            'email' => 'admin.b@example.test',
            'phone' => '+2000000080',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
        ]);

        $response = $this->actingAs($this->adminA, 'tenant-api')
            ->getJson('/api/tenant/v1/tenant-admins/'.$tenantBAdmin->id);

        $response->assertNotFound();
        $response->assertJsonPath('statusCode', 404);
    }

    /**
     * 200 — show on own tenant's admin succeeds.
     */
    public function test_show_on_own_admin_succeeds(): void
    {
        $response = $this->actingAs($this->adminA, 'tenant-api')
            ->getJson('/api/tenant/v1/tenant-admins/'.$this->adminA->id);

        $response->assertOk();
        $response->assertJsonPath('data.id', $this->adminA->id);
        $response->assertJsonPath('data.role.id', $this->roleA->id);
    }

    public function test_staff_detail_omits_a_role_from_another_tenant(): void
    {
        $role = $this->createRole($this->tenantB);
        $staff = TenantAdmin::create([
            'tenant_id' => $this->tenantA->id,
            'role_id' => $role->id,
            'name' => 'Staff',
            'username' => 'staff_mismatch',
            'email' => 'staff.mismatch@example.test',
            'phone' => '+2000000010',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
        ]);

        $this->actingAs($this->adminA, 'tenant-api')
            ->getJson('/api/tenant/v1/tenant-admins/'.$staff->id)
            ->assertOk()->assertJsonPath('data.role', null);
    }

    /**
     * 404 — show on a missing id returns 404.
     */
    public function test_show_on_missing_id_returns_404(): void
    {
        $response = $this->actingAs($this->adminA, 'tenant-api')
            ->getJson('/api/tenant/v1/tenant-admins/999999');

        $response->assertNotFound();
        $response->assertJsonPath('statusCode', 404);
    }

    private function createRole(Tenant $tenant): TenantRole
    {
        $role = TenantRole::create([
            'tenant_id' => $tenant->id,
            'permission_type' => 'all',
            'permissions' => null,
        ]);
        $role->translateOrNew('en')->name = 'Role for '.$tenant->code;
        $role->save();

        return $role->fresh();
    }
}
