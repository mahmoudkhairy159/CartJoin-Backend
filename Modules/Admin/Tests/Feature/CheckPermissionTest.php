<?php

declare(strict_types=1);

namespace Modules\Admin\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Tests\TestCase;

/**
 * REQ-025-001 / US1 — Response Envelope Correctness for CheckPermission.
 *
 * Constitution Principle IV (Layered Guards and RBAC): a permission-denied
 * response for an authenticated-but-unauthorized admin must carry HTTP 403,
 * with the JSON body's `statusCode` field also reading 403 — the status code
 * and body must agree (the {data,success,statusCode,message} envelope contract).
 *
 * Before this audit the middleware returned HTTP 401 while the body claimed
 * `statusCode: 403`; the two disagreed. These tests pin the fix and guard the
 * regression: the unauthenticated path stays 401 (that is `auth:admin-api`'s
 * responsibility, untouched by this change).
 *
 * The `admins.show` route is used as the permission-guarded probe; any guarded
 * route would do — the middleware is shared across every `permission:*` key.
 *
 * NOTE: RefreshDatabase is used. The repo's cross-module migration graph needs
 * `php artisan module:migrate-fresh-ordered` for a clean ordering in some
 * flows, but the Admin tables (admins/roles/role_translations) are
 * self-contained and migrate cleanly under plain `RefreshDatabase`.
 */
class CheckPermissionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * An authenticated admin lacking the required permission receives HTTP
     * 403 whose body `statusCode` field also reads 403 (T004).
     */
    public function test_admin_without_permission_receives_http_403_with_matching_body_status(): void
    {
        $admin = $this->adminWithPermission(granted: false);

        $response = $this->actingAs($admin, 'admin-api')
            ->getJson('/api/admin/v1/admins');

        // HTTP status and body `statusCode` now agree at 403 (REQ-025-001).
        $response->assertForbidden();
        $response->assertJsonPath('statusCode', 403);
        $response->assertJsonPath('success', false);
    }

    /**
     * An unauthenticated request still receives HTTP 401 — `auth:admin-api`
     * handles this before CheckPermission runs, and REQ-025-001 must not
     * change that (T005, regression guard).
     */
    public function test_unauthenticated_request_still_receives_http_401(): void
    {
        $response = $this->getJson('/api/admin/v1/admins');

        $response->assertUnauthorized();
    }

    /**
     * An authenticated admin WITH the required permission is allowed through
     * the middleware (positive control — the fix did not over-restrict).
     */
    public function test_admin_with_permission_is_allowed_through_middleware(): void
    {
        $admin = $this->adminWithPermission(granted: true);

        $response = $this->actingAs($admin, 'admin-api')
            ->getJson('/api/admin/v1/admins');

        // Permission gate passed — the request reaches the controller/service.
        // With an empty admins table (besides the actor) this still 200s.
        $response->assertOk();
    }

    private function adminWithPermission(bool $granted): Admin
    {
        $role = Role::create([
            'permission_type' => Role::PERMISSION_TYPE_CUSTOM,
            'permissions' => $granted ? ['admins.show'] : [],
        ]);

        return Admin::create([
            'name' => $granted ? 'Granted Admin' : 'Denied Admin',
            'username' => $granted ? 'granted_admin' : 'denied_admin',
            'email' => ($granted ? 'granted' : 'denied').'@example.test',
            'phone' => $granted ? '2000000001' : '2000000002',
            'password' => 'secret',
            'role_id' => $role->id,
            'is_active' => 1,
        ]);
    }
}
