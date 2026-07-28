<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Tests\TestCase;

/**
 * REQ-028-009 (MEDIUM) / US6 — CheckPermission middleware returns HTTP 403
 * with a matching body `statusCode: 403` for an authenticated-but-unauthorized
 * tenant admin.
 *
 * Constitution Principle IV (Layered Guards and RBAC): before this audit the
 * middleware returned HTTP 401 while the body claimed `statusCode: 403` — the
 * HTTP status and body disagreed. The fix mirrors `Modules/Admin`'s already
 * audited sibling (`specs/025-admin-audit` REQ-025-001). The unauthenticated
 * path stays HTTP 401 (that is `auth:tenant-api`'s job, untouched).
 *
 * NOTE: per the human override in `prompt.md`, this test file is **written but
 * not executed** — it exists for a later human run.
 */
class CheckPermissionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * An authenticated tenant admin lacking the required permission receives
     * HTTP 403 whose body `statusCode` field also reads 403.
     */
    public function test_tenant_admin_without_permission_receives_http_403_with_matching_body_status(): void
    {
        $denied = $this->tenantAdmin(granted: false);

        $response = $this->actingAs($denied, 'tenant-api')
            ->getJson('/api/tenant/v1/tenant-admins');

        $response->assertForbidden();
        $response->assertJsonPath('statusCode', 403);
        $response->assertJsonPath('success', false);
    }

    /**
     * An unauthenticated request still receives HTTP 401 — `auth:tenant-api`
     * handles this before CheckPermission runs (regression guard).
     */
    public function test_unauthenticated_request_still_receives_http_401(): void
    {
        $response = $this->getJson('/api/tenant/v1/tenant-admins');

        $response->assertUnauthorized();
    }

    /**
     * An authenticated tenant admin WITH the required permission is allowed
     * through the middleware (positive control — the fix did not over-restrict).
     */
    public function test_tenant_admin_with_permission_is_allowed_through_middleware(): void
    {
        $granted = $this->tenantAdmin(granted: true);

        $response = $this->actingAs($granted, 'tenant-api')
            ->getJson('/api/tenant/v1/tenant-admins');

        $response->assertOk();
    }

    private function tenantAdmin(bool $granted): TenantAdmin
    {
        $tenant = Tenant::create([
            'code' => $granted ? 'GRANTED_T' : 'DENIED_T',
            'email' => ($granted ? 'granted' : 'denied').'@tenant.example.test',
            'phone' => $granted ? '+1000000100' : '+1000000200',
            'is_active' => 1,
        ]);

        $role = TenantRole::create([
            'tenant_id' => $tenant->id,
            'permission_type' => TenantRole::PERMISSION_TYPE_CUSTOM,
            'permissions' => $granted ? ['tenant-admins.show'] : [],
        ]);
        $role->translateOrNew('en')->name = $granted ? 'Granted' : 'Denied';
        $role->save();

        return TenantAdmin::create([
            'tenant_id' => $tenant->id,
            'role_id' => $role->id,
            'name' => $granted ? 'Granted Admin' : 'Denied Admin',
            'username' => $granted ? 'granted_admin_t' : 'denied_admin_t',
            'email' => ($granted ? 'granted' : 'denied').'@admin.example.test',
            'phone' => $granted ? '+2000000101' : '+2000000202',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
        ]);
    }
}
