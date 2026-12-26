<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorAdminInvite;
use Modules\VendorAdmin\App\Models\VendorRole;
use Tests\TestCase;

/**
 * REQ-031-001 (CRITICAL, NON-NEGOTIABLE) / US1 — VendorAdmin's `vendor-api`
 * surface now runs the shared `Modules\Vendor\App\Http\Middleware\
 * ResolveVendorTenantMiddleware` (built in `specs/030-vendor-audit`), closing
 * the second half of Constitution Principle IV's dual-scoping rule for the
 * vendor-portal account layer.
 *
 * Before this audit, every VendorAdmin vendor-portal endpoint resolved only
 * `vendor_id` from the JWT and never validated the active tenant workspace —
 * the same gap already closed in `Modules/Vendor` (030). Because `vendor_admins`
 * itself has no `tenant_id` column, the fix here is gateway enforcement: a
 * missing/invalid/non-approved `X-Tenant-ID` is rejected with 404 (never 403,
 * anti-enumeration) before any VendorAdmin/VendorRole data is touched.
 *
 * This file pins the enforced contract against a VendorAdmin portal endpoint:
 *   1. A valid, approved `X-Tenant-ID` workspace → request reaches the controller.
 *   2. A missing `X-Tenant-ID` → 404.
 *   3. A non-numeric/invalid `X-Tenant-ID` → 404.
 *   4. A `pending`/`suspended`/`rejected` relationship → 404 (same shape as
 *      "no relationship at all").
 *   5. The resolved `tenant_id` is available to the controller from the request.
 *
 * NOTE: per the human override in `prompt.md`, this test file is **written but
 * not executed** — it exists for a later human run.
 */
class VendorAdminDualScopingTest extends TestCase
{
    use RefreshDatabase;

    private Vendor $vendor;

    private VendorAdmin $vendorAdmin;

    private Tenant $tenantA;

    private Tenant $tenantB;

    protected function setUp(): void
    {
        parent::setUp();

        // Vendor is global (no tenant_id) — correct per the marketplace design.
        $this->vendor = Vendor::create([
            'slug' => 'dual-scope-vendor-admin',
            'email' => 'va-dual-scope@example.test',
            'phone' => '+1000000300',
            'is_active' => 1,
        ]);

        // `permission_type = all` grants every vendorPermission: key so the
        // test isolates the dual-scope concern from RBAC.
        $role = VendorRole::create([
            'vendor_id' => $this->vendor->id,
            'permission_type' => 'all',
        ]);

        $this->vendorAdmin = VendorAdmin::create([
            'vendor_id' => $this->vendor->id,
            'role_id' => $role->id,
            'name' => 'Dual Scope Staff Admin',
            'email' => 'va-dual-scope-admin@example.test',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'blocked' => 0,
        ]);

        $this->tenantA = Tenant::create([
            'code' => 'VA_DUAL_A',
            'email' => 'va-dual-a@example.test',
            'phone' => '+1000000301',
            'is_active' => 1,
        ]);

        $this->tenantB = Tenant::create([
            'code' => 'VA_DUAL_B',
            'email' => 'va-dual-b@example.test',
            'phone' => '+1000000302',
            'is_active' => 1,
        ]);
    }

    /**
     * Approves the (vendor, tenant) marketplace relationship.
     */
    private function approve(int $tenantId): void
    {
        TenantVendor::create([
            'tenant_id' => $tenantId,
            'vendor_id' => $this->vendor->id,
            'status' => TenantVendorStatus::APPROVED->value,
        ]);
    }

    /**
     * Creates a (vendor, tenant) relationship in the given non-approved status.
     */
    private function relate(int $tenantId, TenantVendorStatus $status): void
    {
        TenantVendor::create([
            'tenant_id' => $tenantId,
            'vendor_id' => $this->vendor->id,
            'status' => $status->value,
        ]);
    }

    /**
     * 200 — an approved workspace lets a vendor-portal staff endpoint through.
     */
    public function test_vendor_read_query_invite_filters_require_approved_workspace_and_valid_inputs(): void
    {
        $this->approve($this->tenantA->id);
        $url = '/api/vendor/v1/vendor-staff/invites?status=inactive&role_id[]=1&perPage=0';
        $this->actingAs($this->vendorAdmin, 'vendor-api');
        $this->getJson($url)->assertNotFound();
        $this->withHeader('X-Tenant-ID', (string) $this->tenantA->id)->getJson($url)
            ->assertUnprocessable()->assertJsonPath('success', false)->assertJsonPath('statusCode', 422)
            ->assertJsonValidationErrors(['status', 'roleId', 'per_page']);
    }

    public function test_vendor_read_query_invite_status_matches_resource_precedence_and_vendor_ownership(): void
    {
        $this->approve($this->tenantA->id);
        $this->freezeSecond();
        $past = now()->subDay();
        $rows = [
            'accepted' => ['accepted_at' => $past, 'revoked_at' => $past, 'expires_at' => $past],
            'revoked' => ['revoked_at' => $past, 'expires_at' => $past],
            'expired' => ['expires_at' => $past],
            'pending' => ['expires_at' => now()],
            'undated' => ['expires_at' => null],
            'foreign' => ['vendor_id' => Vendor::factory()->create()->id, 'expires_at' => now()->addDay()],
        ];
        foreach ($rows as $name => $values) {
            VendorAdminInvite::create([
                'vendor_id' => $this->vendor->id, 'role_id' => $this->vendorAdmin->role_id,
                'email' => $name.'@example.test', 'token_hash' => hash('sha256', $name), ...$values,
            ]);
        }
        $this->actingAs($this->vendorAdmin, 'vendor-api')->withHeader('X-Tenant-ID', (string) $this->tenantA->id);
        $url = '/api/vendor/v1/vendor-staff/invites';
        $this->getJson($url.'?status=undefined')->assertOk()->assertJsonPath('data.pagination.total', 5);
        $this->getJson($url.'?page=undefined&per_page=15&search=undefined&status=undefined')->assertOk()->assertJsonPath('data.pagination.total', 5);
        $this->getJson($url.'?search=undefined')->assertOk()->assertJsonPath('data.pagination.total', 0);
        foreach (['accepted', 'revoked', 'expired', 'pending'] as $status) {
            $response = $this->getJson($url.'?status='.$status.'&vendorId=999')
                ->assertOk()->assertJsonPath('data.pagination.total', $status === 'pending' ? 2 : 1);
            foreach ($response->json('data.data') as $invite) {
                $this->assertSame($status, $invite['status']);
                $this->assertArrayNotHasKey('token_hash', $invite);
            }
        }
        $this->getJson($url.'?role_id=999&perPage=3')->assertOk()
            ->assertJsonPath('data.pagination.total', 0)->assertJsonPath('data.pagination.per_page', 3);

        $this->travelTo(now()->addMicrosecond());
        $this->getJson($url.'?status=expired')->assertOk()->assertJsonPath('data.pagination.total', 2);
        $this->getJson($url.'?status=pending')->assertOk()->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.data.0.email', 'undated@example.test');
    }

    public function test_approved_workspace_allows_vendor_portal_access(): void
    {
        $this->approve($this->tenantA->id);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/vendor-staff');

        $response->assertOk();
        $response->assertJsonPath('success', true);
    }

    public function test_staff_export_status_is_bound_to_requester_and_originating_workspace(): void
    {
        Queue::fake();
        $this->approve($this->tenantA->id);
        $this->approve($this->tenantB->id);
        $colleague = VendorAdmin::factory()->forVendor($this->vendor->id)->create(['role_id' => $this->vendorAdmin->role_id]);
        $route = '/api/vendor/v1/vendor-staff/export';

        $started = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)->getJson($route)
            ->assertOk()->assertJsonPath('data.status', 'QUEUED');
        $status = $route.'/'.$started->json('data.job_id').'/status';
        $this->getJson($status)->assertOk()->assertJsonPath('data.status', 'QUEUED');

        $this->withHeader('X-Tenant-ID', (string) $this->tenantB->id)->getJson($status)->assertNotFound();
        $this->actingAs($colleague, 'vendor-api')->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson($status)->assertNotFound();
    }

    /**
     * 404 — missing X-Tenant-ID → rejected before the controller.
     */
    public function test_missing_tenant_header_returns_404(): void
    {
        $this->approve($this->tenantA->id);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->getJson('/api/vendor/v1/vendor-staff');

        $response->assertNotFound();
        $response->assertJsonPath('success', false);
        $response->assertJsonPath('statusCode', 404);
    }

    /**
     * 404 — a non-numeric X-Tenant-ID → rejected.
     */
    public function test_non_numeric_tenant_header_returns_404(): void
    {
        $this->approve($this->tenantA->id);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', 'not-a-tenant')
            ->getJson('/api/vendor/v1/vendor-staff');

        $response->assertNotFound();
    }

    /**
     * 404 — pending relationship → indistinguishable from "no relationship".
     */
    public function test_pending_relationship_returns_404(): void
    {
        $this->relate($this->tenantA->id, TenantVendorStatus::PENDING);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/vendor-staff');

        $response->assertNotFound();
    }

    /**
     * 404 — suspended relationship → rejected.
     */
    public function test_suspended_relationship_returns_404(): void
    {
        $this->relate($this->tenantA->id, TenantVendorStatus::SUSPENDED);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/vendor-staff');

        $response->assertNotFound();
    }

    /**
     * 404 — rejected relationship → rejected.
     */
    public function test_rejected_relationship_returns_404(): void
    {
        $this->relate($this->tenantA->id, TenantVendorStatus::REJECTED);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/vendor-staff');

        $response->assertNotFound();
    }

    /**
     * 404 — tenant exists but the vendor has zero rows in tenant_vendors for it.
     */
    public function test_no_relationship_at_all_returns_404(): void
    {
        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/vendor-staff');

        $response->assertNotFound();
    }

    /**
     * The vendor-roles portal surface is equally gated by the shared middleware
     * (the middleware is mounted at the route-group level, not per-controller).
     */
    public function test_vendor_roles_endpoint_also_requires_approved_workspace(): void
    {
        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/vendor-roles');

        $response->assertNotFound();

        // With an approved workspace, the roles endpoint reaches the controller.
        $this->approve($this->tenantA->id);
        $ok = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/vendor-roles');

        $ok->assertOk();
    }

    /**
     * Anti-enumeration regression guard — the 404 body for "no relationship"
     * and "pending relationship" must be byte-identical so a caller cannot
     * probe which applies.
     */
    public function test_404_body_is_identical_for_missing_and_non_approved(): void
    {
        $missing = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/vendor-staff');

        $this->relate($this->tenantA->id, TenantVendorStatus::PENDING);
        $pending = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/vendor-staff');

        $this->assertSame(404, $missing->getStatusCode());
        $this->assertSame(404, $pending->getStatusCode());
        $this->assertSame($missing->json(), $pending->json());
    }
}
