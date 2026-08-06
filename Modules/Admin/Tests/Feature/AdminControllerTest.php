<?php

declare(strict_types=1);

namespace Modules\Admin\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Tests\TestCase;

/**
 * REQ-025-004 / US3 — baseline feature-test coverage for the Admin module.
 *
 * Constitution Principle VII (Observability and Testability): the module had
 * zero test coverage before this audit. This suite pins the six canonical
 * cases (401 unauthenticated, 403 unauthorized, 422 validation failure,
 * 200/201 successful CRUD, 404 not-found) for the `admins` resource so a
 * future refactor cannot silently break auth/permission/validation/CRUD.
 *
 * Zero behavior regression for everything already working: the positive
 * (200/201) and not-found (404) paths assert the existing envelope contract
 * ({data, success, statusCode, message}) rather than any new behavior.
 */
class AdminControllerTest extends TestCase
{
    use RefreshDatabase;

    private Admin $superAdmin;

    private Role $role;

    protected function setUp(): void
    {
        parent::setUp();

        // A permission_type=all role grants every permission key, so the actor
        // can exercise the success paths; a separate restricted role is built
        // per-test for the 403 case.
        $this->role = Role::create([
            'permission_type' => Role::PERMISSION_TYPE_ALL,
            'permissions' => null,
        ]);

        $this->superAdmin = Admin::create([
            'name' => 'Platform Super Admin',
            'username' => 'platform_super_admin',
            'email' => 'super@example.test',
            'phone' => '+2000000000',
            'password' => 'Secret-1!',
            'role_id' => $this->role->id,
            'is_active' => 1,
        ]);
    }

    /**
     * 401 — unauthenticated request is rejected by `auth:admin-api`.
     */
    public function test_unauthenticated_request_is_rejected(): void
    {
        $this->getJson('/api/admin/v1/admins')->assertUnauthorized();
    }

    /**
     * 403 — authenticated admin lacking `admins.show` is denied by the
     * `permission:admins.show` middleware (now HTTP 403 with matching body).
     */
    public function test_admin_without_permission_is_forbidden(): void
    {
        $denied = $this->deniedAdmin();

        $response = $this->actingAs($denied, 'admin-api')->getJson('/api/admin/v1/admins');

        $response->assertForbidden();
        $response->assertJsonPath('statusCode', 403);
    }

    /**
     * 422 — store validation failure returns the 422 envelope from
     * BaseFormRequest::failedValidation().
     */
    public function test_store_validation_failure_returns_422(): void
    {
        $response = $this->actingAs($this->superAdmin, 'admin-api')
            ->postJson('/api/admin/v1/admins', [
                // missing required fields (name, email, phone, role_id, password)
                'name' => 'short',
            ]);

        $response->assertStatus(422);
        $response->assertJsonPath('statusCode', 422);
    }

    /**
     * 201 — successful create returns the created-successfully envelope.
     */
    public function test_store_creates_admin_and_returns_201(): void
    {
        $response = $this->actingAs($this->superAdmin, 'admin-api')
            ->postJson('/api/admin/v1/admins', [
                'name' => 'Newly Created Admin',
                'username' => 'newly_created_admin',
                'email' => 'new@example.test',
                'phone' => '+2010000001',
                'role_id' => $this->role->id,
                'is_active' => 1,
                'blocked' => 0,
                'password' => 'Sup3rSecret!1',
                'password_confirmation' => 'Sup3rSecret!1',
            ]);

        $response->assertStatus(201);
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('statusCode', 201);
        $this->assertDatabaseHas('admins', ['email' => 'new@example.test']);
    }

    /**
     * 200 — successful list + update return the success envelope.
     */
    public function test_index_and_update_succeed_with_200(): void
    {
        // list
        $list = $this->actingAs($this->superAdmin, 'admin-api')->getJson('/api/admin/v1/admins');
        $list->assertOk();
        $list->assertJsonPath('success', true);

        // update (REQ-025-006: route id resolved via $this->route('id'))
        $target = Admin::create([
            'name' => 'Editable Admin Person',
            'username' => 'editable_admin',
            'email' => 'editable@example.test',
            'phone' => '+2010000002',
            'password' => 'Sup3rSecret!2',
            'role_id' => $this->role->id,
            'is_active' => 1,
        ]);

        $update = $this->actingAs($this->superAdmin, 'admin-api')
            ->putJson('/api/admin/v1/admins/'.$target->id, [
                'name' => 'Renamed Admin Person',
                'email' => 'editable@example.test',
                'phone' => '+2010000003',
                'role_id' => $this->role->id,
                'is_active' => 1,
                'blocked' => 0,
            ]);

        $update->assertOk();
        $update->assertJsonPath('success', true);
        $update->assertJsonPath('statusCode', 200);
        $this->assertSame('Renamed Admin Person', Admin::find($target->id)->name);
    }

    /**
     * 404 — operating on a nonexistent admin ID returns the not-found envelope.
     */
    public function test_show_on_missing_id_returns_404(): void
    {
        $response = $this->actingAs($this->superAdmin, 'admin-api')
            ->getJson('/api/admin/v1/admins/999999');

        $response->assertNotFound();
        $response->assertJsonPath('statusCode', 404);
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
