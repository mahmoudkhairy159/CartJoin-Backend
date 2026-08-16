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
            'permission_type' => 'all',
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
            'permission_type' => 'custom',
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
            'permission_type' => 'custom',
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

    // ──────────────────────────────────────────────────────────────────
    //  BUG-002 — deactivate must be idempotent (always is_active = 0),
    //  never toggle/reactivate. Reactivation is a distinct route+permission.
    // ──────────────────────────────────────────────────────────────────

    /**
     * BUG-002 reproduction — deactivating an already-inactive admin must NOT
     * reactivate it. Before the fix, toggleIsActive() flipped 0 back to 1.
     */
    public function test_deactivate_is_idempotent_for_inactive_admin(): void
    {
        $target = Admin::create([
            'name' => 'Already Inactive',
            'username' => 'already_inactive',
            'email' => 'alreadyinactive@example.test',
            'phone' => '+2010000010',
            'password' => 'Sup3rSecret!10',
            'role_id' => $this->role->id,
            'is_active' => 0,
        ]);

        $r1 = $this->actingAs($this->superAdmin, 'admin-api')
            ->postJson('/api/admin/v1/admins/'.$target->id.'/deactivate');
        $r1->assertOk();
        $r1->assertJsonPath('success', true);

        $r2 = $this->actingAs($this->superAdmin, 'admin-api')
            ->postJson('/api/admin/v1/admins/'.$target->id.'/deactivate');
        $r2->assertOk();
        $r2->assertJsonPath('success', true);

        $this->assertSame(0, (int) Admin::find($target->id)->is_active);
    }

    /**
     * BUG-002 reproduction — a second deactivate request after a successful
     * one must leave the target inactive (not flip it back to active).
     */
    public function test_deactivate_then_retry_keeps_admin_inactive(): void
    {
        $target = Admin::create([
            'name' => 'Retry Target',
            'username' => 'retry_target',
            'email' => 'retrytarget@example.test',
            'phone' => '+2010000011',
            'password' => 'Sup3rSecret!11',
            'role_id' => $this->role->id,
            'is_active' => 1,
        ]);

        $first = $this->actingAs($this->superAdmin, 'admin-api')
            ->postJson('/api/admin/v1/admins/'.$target->id.'/deactivate');
        $first->assertOk();
        $first->assertJsonPath('success', true);
        $this->assertSame(0, (int) Admin::find($target->id)->is_active);

        // Retried request (e.g. after a client timeout / double-click).
        $retry = $this->actingAs($this->superAdmin, 'admin-api')
            ->postJson('/api/admin/v1/admins/'.$target->id.'/deactivate');
        $retry->assertOk();
        $retry->assertJsonPath('success', true);
        $this->assertSame(0, (int) Admin::find($target->id)->is_active);
    }

    /**
     * BUG-002 — the deactivate route must never result in is_active = 1,
     * regardless of starting state or request count.
     */
    public function test_deactivate_never_reactivates(): void
    {
        $target = Admin::create([
            'name' => 'Never Reactivate',
            'username' => 'never_reactivate',
            'email' => 'neverreactivate@example.test',
            'phone' => '+2010000012',
            'password' => 'Sup3rSecret!12',
            'role_id' => $this->role->id,
            'is_active' => 1,
        ]);

        // Three identical deactivate requests; none may leave it active.
        for ($i = 0; $i < 3; $i++) {
            $this->actingAs($this->superAdmin, 'admin-api')
                ->postJson('/api/admin/v1/admins/'.$target->id.'/deactivate')
                ->assertOk();
            $this->assertSame(0, (int) Admin::find($target->id)->is_active);
        }
    }

    /**
     * BUG-002 — reactivation is a distinct route that sets is_active = 1.
     */
    public function test_reactivate_sets_inactive_admin_active(): void
    {
        $target = Admin::create([
            'name' => 'Reactivate Target',
            'username' => 'reactivate_target',
            'email' => 'reactivatesets@example.test',
            'phone' => '+2010000013',
            'password' => 'Sup3rSecret!13',
            'role_id' => $this->role->id,
            'is_active' => 0,
        ]);

        $r = $this->actingAs($this->superAdmin, 'admin-api')
            ->postJson('/api/admin/v1/admins/'.$target->id.'/reactivate');
        $r->assertOk();
        $r->assertJsonPath('success', true);
        $this->assertSame(1, (int) Admin::find($target->id)->is_active);
    }

    /**
     * BUG-002 — reactivate is idempotent for an already-active admin.
     */
    public function test_reactivate_is_idempotent_for_active_admin(): void
    {
        $target = Admin::create([
            'name' => 'Already Active',
            'username' => 'already_active',
            'email' => 'alreadyactive@example.test',
            'phone' => '+2010000014',
            'password' => 'Sup3rSecret!14',
            'role_id' => $this->role->id,
            'is_active' => 1,
        ]);

        $r = $this->actingAs($this->superAdmin, 'admin-api')
            ->postJson('/api/admin/v1/admins/'.$target->id.'/reactivate');
        $r->assertOk();
        $r->assertJsonPath('success', true);
        $this->assertSame(1, (int) Admin::find($target->id)->is_active);
    }

    /**
     * SEC-003 — an authenticated admin lacking `admins.deactivate` must be
     * denied (403) and the target row must be left unchanged.
     */
    public function test_deactivate_requires_permission(): void
    {
        $caller = $this->adminWithPermissions(['admins.show'], 'NoDeactivate');
        $target = Admin::create([
            'name' => 'Protected Target',
            'username' => 'protected_target',
            'email' => 'protectedtarget@example.test',
            'phone' => '+2010000015',
            'password' => 'Sup3rSecret!15',
            'role_id' => $this->role->id,
            'is_active' => 1,
        ]);

        $r = $this->actingAs($caller, 'admin-api')
            ->postJson('/api/admin/v1/admins/'.$target->id.'/deactivate');
        $r->assertForbidden();
        $r->assertJsonPath('statusCode', 403);
        $this->assertSame(1, (int) Admin::find($target->id)->is_active);
    }

    /**
     * SEC-003 — an authenticated admin lacking `admins.reactivate` must be
     * denied (403) and the target row must be left unchanged.
     */
    public function test_reactivate_requires_permission(): void
    {
        $caller = $this->adminWithPermissions(['admins.show'], 'NoReactivate');
        $target = Admin::create([
            'name' => 'Inactive Protected',
            'username' => 'inactive_protected',
            'email' => 'inactiveprotected@example.test',
            'phone' => '+2010000016',
            'password' => 'Sup3rSecret!16',
            'role_id' => $this->role->id,
            'is_active' => 0,
        ]);

        $r = $this->actingAs($caller, 'admin-api')
            ->postJson('/api/admin/v1/admins/'.$target->id.'/reactivate');
        $r->assertForbidden();
        $r->assertJsonPath('statusCode', 403);
        $this->assertSame(0, (int) Admin::find($target->id)->is_active);
    }

    /**
     * BUG-002 — operating on a nonexistent admin id returns the 404 envelope,
     * not a 500.
     */
    public function test_deactivate_on_missing_id_returns_404(): void
    {
        $r = $this->actingAs($this->superAdmin, 'admin-api')
            ->postJson('/api/admin/v1/admins/999999/deactivate');
        $r->assertNotFound();
        $r->assertJsonPath('statusCode', 404);
    }

    // ──────────────────────────────────────────────────────────────────
    //  POST /admins/{id}/toggle-status — explicit, honestly named toggle
    //  endpoint. Distinct from the idempotent deactivate/reactivate routes;
    //  intentionally NON-idempotent (two calls return to the original state).
    // ──────────────────────────────────────────────────────────────────

    /**
     * toggle-status flips an active admin to inactive.
     */
    public function test_toggle_status_deactivates_active_admin(): void
    {
        $target = Admin::create([
            'name' => 'Toggle Active',
            'username' => 'toggle_active',
            'email' => 'toggleactive@example.test',
            'phone' => '+2010000017',
            'password' => 'Sup3rSecret!17',
            'role_id' => $this->role->id,
            'is_active' => 1,
        ]);

        $r = $this->actingAs($this->superAdmin, 'admin-api')
            ->postJson('/api/admin/v1/admins/'.$target->id.'/toggle-status');
        $r->assertOk();
        $r->assertJsonPath('success', true);
        $this->assertSame(0, (int) Admin::find($target->id)->is_active);
    }

    /**
     * toggle-status flips an inactive admin to active.
     */
    public function test_toggle_status_reactivates_inactive_admin(): void
    {
        $target = Admin::create([
            'name' => 'Toggle Inactive',
            'username' => 'toggle_inactive',
            'email' => 'toggleinactive@example.test',
            'phone' => '+2010000018',
            'password' => 'Sup3rSecret!18',
            'role_id' => $this->role->id,
            'is_active' => 0,
        ]);

        $r = $this->actingAs($this->superAdmin, 'admin-api')
            ->postJson('/api/admin/v1/admins/'.$target->id.'/toggle-status');
        $r->assertOk();
        $r->assertJsonPath('success', true);
        $this->assertSame(1, (int) Admin::find($target->id)->is_active);
    }

    /**
     * toggle-status is intentionally non-idempotent: two calls return the
     * admin to its original state. This is the expected behavior of an
     * explicit toggle endpoint and does not contradict BUG-002 (which only
     * requires deactivate/reactivate to be idempotent).
     */
    public function test_toggle_status_round_trip_restores_original_state(): void
    {
        $target = Admin::create([
            'name' => 'Round Trip',
            'username' => 'round_trip',
            'email' => 'roundtrip@example.test',
            'phone' => '+2010000019',
            'password' => 'Sup3rSecret!19',
            'role_id' => $this->role->id,
            'is_active' => 1,
        ]);

        $first = $this->actingAs($this->superAdmin, 'admin-api')
            ->postJson('/api/admin/v1/admins/'.$target->id.'/toggle-status');
        $first->assertOk();
        $this->assertSame(0, (int) Admin::find($target->id)->is_active);

        $second = $this->actingAs($this->superAdmin, 'admin-api')
            ->postJson('/api/admin/v1/admins/'.$target->id.'/toggle-status');
        $second->assertOk();
        $this->assertSame(1, (int) Admin::find($target->id)->is_active);
    }

    /**
     * toggle-status is gated under admins.update (matching every sibling
     * module's convention); a read-only admin is denied.
     */
    public function test_toggle_status_requires_admins_update_permission(): void
    {
        $caller = $this->adminWithPermissions(['admins.show'], 'NoToggle');
        $target = Admin::create([
            'name' => 'Toggle Protected',
            'username' => 'toggle_protected',
            'email' => 'toggleprotected@example.test',
            'phone' => '+2010000020',
            'password' => 'Sup3rSecret!20',
            'role_id' => $this->role->id,
            'is_active' => 1,
        ]);

        $r = $this->actingAs($caller, 'admin-api')
            ->postJson('/api/admin/v1/admins/'.$target->id.'/toggle-status');
        $r->assertForbidden();
        $r->assertJsonPath('statusCode', 403);
        $this->assertSame(1, (int) Admin::find($target->id)->is_active);
    }

    /**
     * toggle-status on a missing id returns 404, not 500.
     */
    public function test_toggle_status_on_missing_id_returns_404(): void
    {
        $r = $this->actingAs($this->superAdmin, 'admin-api')
            ->postJson('/api/admin/v1/admins/999999/toggle-status');
        $r->assertNotFound();
        $r->assertJsonPath('statusCode', 404);
    }

    // ──────────────────────────────────────────────────────────────────
    //  SEC-002 — grant ceiling / protected-identity policy
    // ──────────────────────────────────────────────────────────────────

    /**
     * SEC-002 — a create-only custom role cannot assign a fully privileged role.
     */
    public function test_create_only_role_cannot_assign_all_permission_role(): void
    {
        $creator = $this->adminWithPermissions(['admins.create'], 'Creator');

        $response = $this->actingAs($creator, 'admin-api')
            ->postJson('/api/admin/v1/admins', [
                'name' => 'Escalated Admin User',
                'username' => 'escalated_admin',
                'email' => 'escalated@example.test',
                'phone' => '+2010000099',
                'role_id' => $this->role->id,
                'is_active' => 1,
                'blocked' => 0,
                'password' => 'Sup3rSecret!1',
                'password_confirmation' => 'Sup3rSecret!1',
            ]);

        $response->assertForbidden();
        $response->assertJsonPath('statusCode', 403);
        $this->assertDatabaseMissing('admins', ['email' => 'escalated@example.test']);
    }

    /**
     * SEC-002 / SEC-003 — even with deactivate permission, a custom-role actor
     * cannot deactivate a fully privileged administrator.
     */
    public function test_custom_role_cannot_deactivate_privileged_admin(): void
    {
        $caller = $this->adminWithPermissions(['admins.deactivate'], 'Deactivator');

        $r = $this->actingAs($caller, 'admin-api')
            ->postJson('/api/admin/v1/admins/'.$this->superAdmin->id.'/deactivate');

        $r->assertForbidden();
        $r->assertJsonPath('statusCode', 403);
        $this->assertSame(1, (int) Admin::find($this->superAdmin->id)->is_active);
    }

    /**
     * SEC-002 — the last active fully privileged administrator cannot be deactivated.
     */
    public function test_cannot_deactivate_last_privileged_admin(): void
    {
        $r = $this->actingAs($this->superAdmin, 'admin-api')
            ->postJson('/api/admin/v1/admins/'.$this->superAdmin->id.'/deactivate');

        $r->assertForbidden();
        $r->assertJsonPath('statusCode', 403);
        $this->assertSame(1, (int) Admin::find($this->superAdmin->id)->is_active);
    }

    public function test_index_sorts_by_name_ascending(): void
    {
        $this->createAdmin([
            'name' => 'Zulu Admin Person',
            'username' => 'zulu_admin',
            'email' => 'zulu@example.test',
            'phone' => '+2011000001',
        ]);
        $this->createAdmin([
            'name' => 'Alpha Admin Person',
            'username' => 'alpha_admin',
            'email' => 'alpha@example.test',
            'phone' => '+2011000002',
        ]);

        $response = $this->actingAs($this->superAdmin, 'admin-api')
            ->getJson('/api/admin/v1/admins?sortBy=name&sortDirection=asc');

        $response->assertOk();
        $names = collect($response->json('data.data'))->pluck('name')->all();
        $sorted = $names;
        sort($sorted, SORT_STRING);
        $this->assertSame($sorted, $names);
    }

    public function test_index_sorts_by_created_at_descending_by_default(): void
    {
        $older = $this->createAdmin([
            'name' => 'Older Admin Person',
            'username' => 'older_admin',
            'email' => 'older@example.test',
            'phone' => '+2011000003',
        ]);
        $newer = $this->createAdmin([
            'name' => 'Newer Admin Person',
            'username' => 'newer_admin',
            'email' => 'newer@example.test',
            'phone' => '+2011000004',
        ]);
        $older->forceFill(['created_at' => now()->subMinutes(10)])->save();
        $newer->forceFill(['created_at' => now()->subMinute()])->save();

        $response = $this->actingAs($this->superAdmin, 'admin-api')
            ->getJson('/api/admin/v1/admins');

        $response->assertOk();
        $ids = collect($response->json('data.data'))->pluck('id')->all();
        $this->assertTrue(array_search($newer->id, $ids, true) < array_search($older->id, $ids, true));
    }

    public function test_index_accepts_camel_case_sort_column(): void
    {
        $inactive = $this->createAdmin([
            'name' => 'Inactive Admin Person',
            'username' => 'inactive_admin',
            'email' => 'inactive@example.test',
            'phone' => '+2011000005',
            'is_active' => 0,
        ]);
        $active = $this->createAdmin([
            'name' => 'Active Admin Person',
            'username' => 'active_listed_admin',
            'email' => 'active-listed@example.test',
            'phone' => '+2011000006',
            'is_active' => 1,
        ]);

        $response = $this->actingAs($this->superAdmin, 'admin-api')
            ->getJson('/api/admin/v1/admins?sortBy=isActive&sortDirection=asc');

        $response->assertOk();
        $ids = collect($response->json('data.data'))->pluck('id')->all();
        $this->assertTrue(array_search($inactive->id, $ids, true) < array_search($active->id, $ids, true));
    }

    public function test_index_ignores_disallowed_sort_column(): void
    {
        $response = $this->actingAs($this->superAdmin, 'admin-api')
            ->getJson('/api/admin/v1/admins?sortBy=password&sortDirection=asc');

        $response->assertOk();
        $response->assertJsonPath('success', true);
    }

    private function createAdmin(array $overrides = []): Admin
    {
        return Admin::create(array_merge([
            'password' => 'Sup3rSecret!9',
            'role_id' => $this->role->id,
            'is_active' => 1,
        ], $overrides));
    }
}
