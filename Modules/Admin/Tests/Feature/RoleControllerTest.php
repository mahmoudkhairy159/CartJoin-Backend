<?php

declare(strict_types=1);

namespace Modules\Admin\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Tests\TestCase;

/**
 * REQ-025-004 / US3 — baseline feature-test coverage for the `roles` resource.
 * REQ-025-007 / US5 — super-admin delete protection now lives in RoleService.
 *
 * Constitution Principle VII (Observability and Testability): pins the six
 * canonical cases (401/403/422/200/201/404) for `roles`. Constitution
 * Principle II (Module-First Architecture): the super-admin delete guard
 * moved out of RoleController into RoleService::deleteOne() (referencing
 * Role::SUPER_ADMIN_ID); T015 asserts the consumer-visible response is
 * unchanged — same message, same status — now sourced from the Service.
 *
 * Supported locales are en/ar (config/laravellocalization.php), so the role
 * translatable payloads provide both.
 */
class RoleControllerTest extends TestCase
{
    use RefreshDatabase;

    private Admin $actor;

    private Role $allPermissionRole;

    protected function setUp(): void
    {
        parent::setUp();

        // Force the id to Role::SUPER_ADMIN_ID rather than relying on this
        // being the first row inserted — auto-increment/rowid allocation
        // under RefreshDatabase is not guaranteed to start at 1 for every
        // driver/test-order combination, and T015 below depends on this row
        // actually being the protected super-admin role.
        $this->allPermissionRole = Role::forceCreate([
            'id' => Role::SUPER_ADMIN_ID,
            'permission_type' => 'all',
            'permissions' => null,
        ]);

        $this->actor = Admin::create([
            'name' => 'Platform Roles Admin',
            'username' => 'platform_roles_admin',
            'email' => 'roles@example.test',
            'phone' => '+2000000200',
            'password' => 'Sup3rSecret!1',
            'role_id' => $this->allPermissionRole->id,
            'is_active' => 1,
        ]);
    }

    /**
     * 401 — unauthenticated request is rejected by `auth:admin-api`.
     */
    public function test_unauthenticated_request_is_rejected(): void
    {
        $this->getJson('/api/admin/v1/roles')->assertUnauthorized();
    }

    /**
     * 403 — authenticated admin lacking `roles.show` is denied.
     */
    public function test_admin_without_permission_is_forbidden(): void
    {
        $denied = $this->deniedAdmin();

        $response = $this->actingAs($denied, 'admin-api')->getJson('/api/admin/v1/roles');

        $response->assertForbidden();
        $response->assertJsonPath('statusCode', 403);
    }

    /**
     * 422 — store validation failure returns the 422 envelope.
     */
    public function test_store_validation_failure_returns_422(): void
    {
        $response = $this->actingAs($this->actor, 'admin-api')
            ->postJson('/api/admin/v1/roles', [
                // missing required translatable name + permission_type
                'permissions' => ['something.show'],
            ]);

        $response->assertStatus(422);
        $response->assertJsonPath('statusCode', 422);
    }

    /**
     * 201 — successful create returns the created-successfully envelope.
     */
    public function test_store_creates_role_and_returns_201(): void
    {
        $response = $this->actingAs($this->actor, 'admin-api')
            ->postJson('/api/admin/v1/roles', [
                'en' => ['name' => 'Manager', 'description' => 'Storefront manager role'],
                'ar' => ['name' => 'مدير', 'description' => 'دور مدير المتجر'],
                'permission_type' => 'custom',
                'permissions' => ['admins.show'],
            ]);

        $response->assertStatus(201);
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('statusCode', 201);
        // The column is a tinyint: the request's `custom` is mapped to
        // `Role::PERMISSION_TYPE_CUSTOM` on the way in, so that is what the row
        // holds. Asserting the request's own wording matched nothing.
        $this->assertDatabaseHas('roles', ['permission_type' => Role::PERMISSION_TYPE_CUSTOM]);
    }

    /**
     * 200 — successful list + update return the success envelope.
     */
    public function test_index_and_update_succeed_with_200(): void
    {
        $list = $this->actingAs($this->actor, 'admin-api')->getJson('/api/admin/v1/roles');
        $list->assertOk();
        $list->assertJsonPath('success', true);

        $target = Role::create([
            'permission_type' => 'custom',
            'permissions' => ['admins.show'],
        ]);
        // Seed a translation row for the en locale (astrotomic translatable).
        $target->translateOrNew('en')->name = 'Editor';
        $target->translateOrNew('en')->description = 'Content editor role';
        $target->save();

        $update = $this->actingAs($this->actor, 'admin-api')
            ->putJson('/api/admin/v1/roles/'.$target->id, [
                'en' => ['name' => 'Senior Editor', 'description' => 'Senior content editor role'],
                'ar' => ['name' => 'محرر أول', 'description' => 'محرر محتوى أول'],
                'permission_type' => 'custom',
                'permissions' => ['admins.show', 'admins.create'],
            ]);

        $update->assertOk();
        $update->assertJsonPath('success', true);
        $update->assertJsonPath('statusCode', 200);
    }

    /**
     * 404 — operating on a nonexistent role ID returns the not-found envelope.
     */
    public function test_show_on_missing_id_returns_404(): void
    {
        $response = $this->actingAs($this->actor, 'admin-api')
            ->getJson('/api/admin/v1/roles/999999');

        $response->assertNotFound();
        $response->assertJsonPath('statusCode', 404);
    }

    /**
     * T015 / REQ-025-007 — deleting the super-admin role is rejected with the
     * SAME message and status code as before the refactor, now produced by
     * RoleService::deleteOne() instead of an inline Controller check.
     */
    public function test_deleting_super_admin_role_is_rejected_by_service(): void
    {
        $response = $this->actingAs($this->actor, 'admin-api')
            ->deleteJson('/api/admin/v1/roles/'.Role::SUPER_ADMIN_ID);

        $response->assertStatus(400);
        $response->assertJsonPath('success', false);
        $response->assertJsonPath('statusCode', 400);
        // Same localized message the inline Controller guard produced before.
        $response->assertJsonPath('message', __('admin::app.roles.cannot-delete-super-admin'));
        // The super-admin role is still present.
        $this->assertNotNull(Role::find(Role::SUPER_ADMIN_ID));
    }

    /**
     * REQ-025-007 — deleting a non-super-admin role still succeeds through the
     * relocated guard (the guard only protects id === SUPER_ADMIN_ID).
     */
    public function test_deleting_non_super_admin_role_succeeds(): void
    {
        $deletable = Role::create([
            'permission_type' => 'custom',
            'permissions' => ['admins.show'],
        ]);

        $response = $this->actingAs($this->actor, 'admin-api')
            ->deleteJson('/api/admin/v1/roles/'.$deletable->id);

        $response->assertOk();
        $response->assertJsonPath('success', true);
        $this->assertNull(Role::find($deletable->id));
    }

    /**
     * DATA-001 — deleting a role that still has administrators assigned is
     * rejected with a 400 carrying the assignment count, and neither the role
     * row nor any admin row is changed. Before the fix, the role row was
     * hard-deleted while assigned admins kept a dangling `role_id`, silently
     * losing every permission (`Admin::hasPermission()` returns false when the
     * `role` relation resolves to null).
     */
    public function test_deleting_an_assigned_role_is_rejected(): void
    {
        $inUse = Role::create([
            'permission_type' => 'custom',
            'permissions' => ['admins.show'],
        ]);

        $assignedAdmin = Admin::create([
            'name' => 'Assigned Admin',
            'username' => 'assigned_admin',
            'email' => 'assigned@example.test',
            'phone' => '+2020000210',
            'password' => 'Sup3rSecret!3',
            'role_id' => $inUse->id,
            'is_active' => 1,
        ]);

        $response = $this->actingAs($this->actor, 'admin-api')
            ->deleteJson('/api/admin/v1/roles/'.$inUse->id);

        $response->assertStatus(400);
        $response->assertJsonPath('success', false);
        $response->assertJsonPath('statusCode', 400);
        $response->assertJsonPath('message', __('admin::app.roles.cannot-delete-in-use', ['count' => 1]));
        // The role row is untouched.
        $this->assertNotNull(Role::find($inUse->id));
        // The admin still references the same role (no orphan, no silent change).
        $this->assertDatabaseHas('admins', [
            'id' => $assignedAdmin->id,
            'role_id' => $inUse->id,
        ]);
    }

    private function deniedAdmin(): Admin
    {
        $restricted = Role::create([
            'permission_type' => 'custom',
            'permissions' => [],
        ]);

        return Admin::create([
            'name' => 'No Roles Permission Admin',
            'username' => 'no_roles_perm',
            'email' => 'noroles@example.test',
            'phone' => '+2020000201',
            'password' => 'Sup3rSecret!2',
            'role_id' => $restricted->id,
            'is_active' => 1,
        ]);
    }

    public function test_index_sorts_by_translated_name_ascending(): void
    {
        $zulu = $this->createTranslatedRole('Zulu Role', 'زولو');
        $alpha = $this->createTranslatedRole('Alpha Role', 'ألفا');

        $response = $this->actingAs($this->actor, 'admin-api')
            ->getJson('/api/admin/v1/roles?sortBy=name&sortDirection=asc');

        $response->assertOk();
        $names = collect($response->json('data.data'))->pluck('name')->filter()->all();
        $this->assertTrue(array_search('Alpha Role', $names, true) < array_search('Zulu Role', $names, true));
        $this->assertContains($alpha->id, collect($response->json('data.data'))->pluck('id')->all());
        $this->assertContains($zulu->id, collect($response->json('data.data'))->pluck('id')->all());
    }

    public function test_index_sorts_by_admins_count_descending(): void
    {
        $empty = $this->createTranslatedRole('Empty Role', 'فارغ');
        $populated = $this->createTranslatedRole('Populated Role', 'ممتلئ');
        Admin::create([
            'name' => 'Counted Admin Person',
            'username' => 'counted_admin',
            'email' => 'counted@example.test',
            'phone' => '+2020000211',
            'password' => 'Sup3rSecret!4',
            'role_id' => $populated->id,
            'is_active' => 1,
        ]);

        $response = $this->actingAs($this->actor, 'admin-api')
            ->getJson('/api/admin/v1/roles?sortBy=adminsCount&sortDirection=desc');

        $response->assertOk();
        $ids = collect($response->json('data.data'))->pluck('id')->all();
        $this->assertTrue(array_search($populated->id, $ids, true) < array_search($empty->id, $ids, true));
    }

    private function createTranslatedRole(string $enName, string $arName): Role
    {
        $role = Role::create([
            'permission_type' => 'custom',
            'permissions' => ['admins.show'],
        ]);
        $role->translateOrNew('en')->name = $enName;
        $role->translateOrNew('en')->description = $enName.' description';
        $role->translateOrNew('ar')->name = $arName;
        $role->translateOrNew('ar')->description = $arName;
        $role->save();

        return $role;
    }
}
