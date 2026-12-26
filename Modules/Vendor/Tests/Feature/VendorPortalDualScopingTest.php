<?php

declare(strict_types=1);

namespace Modules\Vendor\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Modules\Vendor\App\Models\VendorAddress;
use Modules\Vendor\App\Models\VendorPayoutAccount;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorRole;
use Tests\TestCase;

/**
 * REQ-030-001 / REQ-030-002 (CRITICAL, NON-NEGOTIABLE) / US1 —
 * `ResolveVendorTenantMiddleware` closes the rollout's second Critical
 * dual-scoping gap on the `vendor-api` surface (Constitution Principle IV).
 *
 * Before this audit, every vendor-portal endpoint resolved only `vendor_id`
 * from the JWT and never validated the second required dimension — the active
 * tenant workspace from `X-Tenant-ID` AND `tenant_vendors.status = approved`.
 * A vendor admin could act on any tenant workspace their vendor happened to
 * have a row for, regardless of approval status.
 *
 * This file pins the enforced contract:
 *   1. A valid, approved `X-Tenant-ID` workspace → request reaches the controller.
 *   2. A missing `X-Tenant-ID` → 404 (anti-enumeration).
 *   3. A non-numeric / invalid `X-Tenant-ID` → 404.
 *   4. A `pending` / `suspended` / `rejected` relationship → 404 (same shape
 *      as "no relationship at all").
 *   5. A `vendor_payout_accounts` row whose `tenant_id` is NOT the active
 *      workspace is invisible (404) even though it shares the caller's
 *      `vendor_id`.
 *
 * Verified passing via `php artisan test Modules/Vendor`.
 */
class VendorPortalDualScopingTest extends TestCase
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
            'slug' => 'dual-scope-vendor',
            'email' => 'dual-scope@example.test',
            'phone' => '+1000000100',
            'is_active' => 1,
        ]);

        // `permission_type = all` grants every vendorPermission: key so the
        // test isolates the dual-scope concern from RBAC.
        $role = VendorRole::create([
            'vendor_id' => $this->vendor->id,
            'permission_type' => VendorRole::PERMISSION_TYPE_ALL,
        ]);

        $this->vendorAdmin = VendorAdmin::create([
            'vendor_id' => $this->vendor->id,
            'role_id' => $role->id,
            'name' => 'Dual Scope Admin',
            'email' => 'dual-scope-admin@example.test',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'blocked' => 0,
        ]);

        $this->tenantA = Tenant::create([
            'code' => 'DUAL_A',
            'email' => 'dual-a@example.test',
            'phone' => '+1000000200',
            'is_active' => 1,
        ]);

        $this->tenantB = Tenant::create([
            'code' => 'DUAL_B',
            'email' => 'dual-b@example.test',
            'phone' => '+1000000201',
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

    public function test_vendor_read_query_validates_filters_only_inside_an_approved_workspace(): void
    {
        $this->approve($this->tenantA->id);
        $this->actingAs($this->vendorAdmin, 'vendor-api');
        $url = '/api/vendor/v1/';
        $this->getJson($url.'vendor-documents?status[]=2')->assertNotFound();
        $this->withHeader('X-Tenant-ID', (string) $this->tenantA->id);
        foreach ([
            'vendor-documents?type=99&status[]=1&expiry=tomorrow' => ['type', 'status', 'expiry'],
            'vendor-addresses?search[]=private&type=99&countryId=-1' => ['search', 'type', 'countryId'],
            'vendor-payout-accounts?isVerified[]=yes&provider[]=stripe&page=0' => ['isVerified', 'provider', 'page'],
        ] as $suffix => $fields) {
            $this->getJson($url.$suffix)->assertUnprocessable()->assertJsonValidationErrors($fields)
                ->assertJsonPath('success', false)->assertJsonPath('statusCode', 422);
        }

        $this->getJson($url.'vendor-documents?type=1&status=2&expiry=undated&perPage=5')
            ->assertOk()->assertJsonPath('data.pagination.per_page', 5);
    }

    public function test_vendor_read_query_payout_boolean_aliases_follow_current_verification(): void
    {
        $this->approve($this->tenantA->id);
        $this->actingAs($this->vendorAdmin, 'vendor-api')->withHeader('X-Tenant-ID', (string) $this->tenantA->id);
        $account = VendorPayoutAccount::create([
            'vendor_id' => $this->vendor->id,
            'tenant_id' => $this->tenantA->id,
            'provider' => 'stripe',
            'external_account_reference' => 'acct_test_verification',
        ]);
        $url = '/api/vendor/v1/vendor-payout-accounts?provider=stripe&';
        foreach (['isVerified=false', 'is_verified=off', 'isVerified=0'] as $query) {
            $this->getJson($url.$query)->assertOk()->assertJsonPath('data.data.0.id', $account->id);
        }
        $this->getJson($url.'isVerified=true')->assertOk()->assertJsonPath('data.pagination.total', 0);

        $account->forceFill([
            'is_verified' => true,
            'verification_version' => fake()->uuid(),
            'verified_at' => now(),
        ])->save();
        foreach (['is_verified=true', 'isVerified=yes', 'isVerified=1'] as $query) {
            $this->getJson($url.$query)->assertOk()->assertJsonPath('data.data.0.id', $account->id);
        }
        $this->getJson($url.'isVerified=false')->assertOk()->assertJsonPath('data.pagination.total', 0);
    }

    public function test_approved_workspace_allows_vendor_portal_access(): void
    {
        $this->approve($this->tenantA->id);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/vendors/me');

        $response->assertOk();
        $response->assertJsonPath('success', true);
    }

    public function test_missing_tenant_header_returns_404(): void
    {
        $this->approve($this->tenantA->id);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->getJson('/api/vendor/v1/vendors/me');

        $response->assertNotFound();
        $response->assertJsonPath('success', false);
        $response->assertJsonPath('statusCode', 404);
    }

    public function test_non_numeric_tenant_header_returns_404(): void
    {
        $this->approve($this->tenantA->id);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', 'not-a-tenant')
            ->getJson('/api/vendor/v1/vendors/me');

        $response->assertNotFound();
    }

    public function test_pending_relationship_returns_404(): void
    {
        $this->relate($this->tenantA->id, TenantVendorStatus::PENDING);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/vendors/me');

        $response->assertNotFound();
    }

    public function test_suspended_relationship_returns_404(): void
    {
        $this->relate($this->tenantA->id, TenantVendorStatus::SUSPENDED);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/vendors/me');

        $response->assertNotFound();
    }

    public function test_rejected_relationship_returns_404(): void
    {
        $this->relate($this->tenantA->id, TenantVendorStatus::REJECTED);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/vendors/me');

        $response->assertNotFound();
    }

    public function test_no_relationship_at_all_returns_404(): void
    {
        // Tenant exists but the vendor has zero rows in tenant_vendors for it.
        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/vendors/me');

        $response->assertNotFound();
    }

    /**
     * REQ-030-002 / quickstart Scenario 2 — a payout account whose tenant_id
     * is Tenant B is invisible when the active workspace is Tenant A, even
     * though both rows share the caller's vendor_id.
     */
    public function test_cross_workspace_payout_account_is_invisible(): void
    {
        $this->approve($this->tenantA->id);
        $this->approve($this->tenantB->id);

        // A payout account tied to Tenant B (same vendor_id).
        $tenantBAccount = VendorPayoutAccount::create([
            'vendor_id' => $this->vendor->id,
            'tenant_id' => $this->tenantB->id,
            'provider' => 'stripe',
            'external_account_reference' => 'acct_b_1',
        ]);

        // Active workspace is Tenant A → the Tenant B account must 404.
        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/vendor-payout-accounts/'.$tenantBAccount->id);

        $response->assertNotFound();

        // Listing under Tenant A must not include the Tenant B account.
        $list = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/vendor-payout-accounts');

        $list->assertOk();
        $list->assertJsonPath('success', true);
        $list->assertJsonMissing(['external_account_reference' => 'acct_b_1']);
    }

    /**
     * REQ-030-002 — a `vendor_addresses` row explicitly scoped to Tenant B
     * (e.g. by Admin) is invisible when the active workspace is Tenant A,
     * even though both rows share the caller's vendor_id. A tenant-agnostic
     * address (`tenant_id IS NULL`) remains visible from either approved
     * workspace.
     */
    public function test_cross_workspace_address_is_invisible(): void
    {
        $this->approve($this->tenantA->id);
        $this->approve($this->tenantB->id);

        // An address tied to Tenant B (same vendor_id).
        $tenantBAddress = VendorAddress::create([
            'vendor_id' => $this->vendor->id,
            'tenant_id' => $this->tenantB->id,
            'type' => 3,
            'line1' => 'Tenant B Warehouse',
        ]);

        // Tenant-agnostic address (portal-created, no tenant_id).
        $agnosticAddress = VendorAddress::create([
            'vendor_id' => $this->vendor->id,
            'type' => 3,
            'line1' => 'Vendor HQ',
        ]);

        // Active workspace is Tenant A → the Tenant B address must 404.
        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/vendor-addresses/'.$tenantBAddress->id);

        $response->assertNotFound();

        // The tenant-agnostic address remains visible from Tenant A.
        $visible = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/vendor-addresses/'.$agnosticAddress->id);

        $visible->assertOk();

        // Listing under Tenant A must not include the Tenant B address.
        $list = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/vendor-addresses');

        $list->assertOk();
        $list->assertJsonMissing(['line1' => 'Tenant B Warehouse']);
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
            ->getJson('/api/vendor/v1/vendors/me');

        $this->relate($this->tenantA->id, TenantVendorStatus::PENDING);
        $pending = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/vendors/me');

        $this->assertSame(404, $missing->getStatusCode());
        $this->assertSame(404, $pending->getStatusCode());
        $this->assertSame($missing->json(), $pending->json());
    }
}
