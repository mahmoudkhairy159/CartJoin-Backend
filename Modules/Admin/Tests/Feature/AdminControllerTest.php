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

    /**
     * Build a custom-role admin holding exactly the given permission keys.
     * Used by the least-privilege regression tests below.
     */
    private function adminWithPermissions(array $permissions, string $tag): Admin
    {
        $role = Role::create([
            'permission_type' => Role::PERMISSION_TYPE_CUSTOM,
            'permissions' => $permissions,
        ]);

        return Admin::create([
            'name' => $tag.' Admin',
            'username' => mb_strtolower(str_replace(' ', '_', $tag)).'_admin',
            'email' => mb_strtolower(str_replace(' ', '', $tag)).'@example.test',
            'phone' => '+2020000'.random_int(1000, 9999),
            'password' => 'Sup3rSecret!9',
            'role_id' => $role->id,
            'is_active' => 1,
        ]);
    }

    /**
     * AUTH-001 regression — `admins.show` alone must permit both index and
     * detail. Before the fix, `show` was accidentally listed in the update
     * middleware, so a read-only role received 403 on GET /admins/{id} despite
     * holding the catalog's show capability.
     */
    public function test_show_only_role_can_list_and_show(): void
    {
        $reader = $this->adminWithPermissions(['admins.show'], 'Reader');
        $target = $this->superAdmin;

        $list = $this->actingAs($reader, 'admin-api')->getJson('/api/admin/v1/admins');
        $list->assertOk();

        $detail = $this->actingAs($reader, 'admin-api')->getJson('/api/admin/v1/admins/'.$target->id);
        $detail->assertOk();
    }

    /**
     * AUTH-001 regression — a read-only (`admins.show`) role must NOT be able
     * to update; update still requires `admins.update` independently.
     */
    public function test_show_only_role_cannot_update(): void
    {
        $reader = $this->adminWithPermissions(['admins.show'], 'Reader');
        $target = Admin::create([
            'name' => 'Update Target',
            'username' => 'update_target',
            'email' => 'updatetarget@example.test',
            'phone' => '+2010000004',
            'password' => 'Sup3rSecret!4',
            'role_id' => $this->role->id,
            'is_active' => 1,
        ]);

        $response = $this->actingAs($reader, 'admin-api')
            ->putJson('/api/admin/v1/admins/'.$target->id, [
                'name' => 'Renamed Target',
                'email' => 'updatetarget@example.test',
                'phone' => '+2010000005',
                'role_id' => $this->role->id,
                'is_active' => 1,
                'blocked' => 0,
            ]);

        $response->assertForbidden();
        $response->assertJsonPath('statusCode', 403);
    }

    /**
     * AUTH-001 regression — `admins.update` alone (without `admins.show`) must
     * NOT grant read access to detail. The two capabilities are independent;
     * show must not be silently required alongside update, nor vice versa.
     */
    public function test_update_only_role_cannot_read_detail(): void
    {
        $editor = $this->adminWithPermissions(['admins.update'], 'Editor');
        $target = $this->superAdmin;

        $detail = $this->actingAs($editor, 'admin-api')->getJson('/api/admin/v1/admins/'.$target->id);

        $detail->assertForbidden();
        $detail->assertJsonPath('statusCode', 403);
    }
}
