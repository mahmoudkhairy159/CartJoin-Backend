<?php

declare(strict_types=1);

namespace Modules\Vendor\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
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
 * REQ-030-007 / US4 — consolidated sub-resource (address / document /
 * payout-account) CRUD coverage across Admin and Vendor-portal surfaces.
 *
 * Builds on `VendorPortalDualScopingTest`'s security assertions by pinning
 * the CRUD envelopes:
 *   - Admin store payout-account 201 + duplicate (vendor_id, tenant_id) → 422
 *   - Admin store address 201 + cross-vendor show still 200
 *   - Vendor-portal payout-account store now resolves `tenant_id` from the
 *     `X-Tenant-ID` workspace (NOT the body) and is gated by an approved
 *     relationship (the dual-scope fix)
 *
 * NOTE: per the human override in `prompt.md`, this test file is **written but
 * not executed** — it exists for a later human run.
 */
class VendorSubResourceCrudTest extends TestCase
{
    use RefreshDatabase;

    private Admin $superAdmin;

    private Vendor $vendor;

    private Tenant $tenant;

    private VendorAdmin $vendorAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = $this->superAdmin();

        $this->tenant = Tenant::create([
            'code' => 'SUB_TENANT',
            'email' => 'sub@example.test',
            'phone' => '+1000000600',
            'is_active' => 1,
        ]);

        $this->vendor = Vendor::create([
            'slug' => 'sub-vendor',
            'email' => 'sub-vendor@example.test',
            'phone' => '+1000000601',
            'is_active' => 1,
        ]);

        TenantVendor::create([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $this->vendor->id,
            'status' => TenantVendorStatus::APPROVED->value,
        ]);

        $role = VendorRole::create([
            'permission_type' => VendorRole::PERMISSION_TYPE_ALL,
        ]);

        $this->vendorAdmin = VendorAdmin::create([
            'vendor_id' => $this->vendor->id,
            'role_id' => $role->id,
            'name' => 'Sub Resource Admin',
            'email' => 'sub-admin@example.test',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'blocked' => 0,
        ]);
    }

    // ------------------------------------------------------------------
    // Admin surface — payout account
    // ------------------------------------------------------------------

    public function test_admin_store_payout_account_returns_201(): void
    {
        $response = $this->actingAs($this->superAdmin, 'admin-api')
            ->postJson('/api/admin/v1/vendor-payout-accounts', [
                'vendor_id' => $this->vendor->id,
                'tenant_id' => $this->tenant->id,
                'provider' => 'stripe',
                'external_account_reference' => 'acct_sub_1',
            ]);

        $response->assertStatus(201);
        $response->assertJsonPath('success', true);
    }

    public function test_admin_store_duplicate_payout_account_returns_422(): void
    {
        VendorPayoutAccount::create([
            'vendor_id' => $this->vendor->id,
            'tenant_id' => $this->tenant->id,
            'provider' => 'stripe',
            'external_account_reference' => 'acct_sub_dup',
            'is_verified' => 0,
        ]);

        $response = $this->actingAs($this->superAdmin, 'admin-api')
            ->postJson('/api/admin/v1/vendor-payout-accounts', [
                'vendor_id' => $this->vendor->id,
                'tenant_id' => $this->tenant->id,
                'provider' => 'paypal',
                'external_account_reference' => 'acct_sub_dup_2',
            ]);

        $response->assertStatus(422);
    }

    // ------------------------------------------------------------------
    // Admin surface — address
    // ------------------------------------------------------------------

    public function test_admin_store_address_returns_201_and_show_returns_200(): void
    {
        $store = $this->actingAs($this->superAdmin, 'admin-api')
            ->postJson('/api/admin/v1/vendor-addresses', [
                'vendor_id' => $this->vendor->id,
                'type' => 3,
                'line1' => '1 Marketplace Way',
            ]);

        $store->assertStatus(201);

        $addressId = VendorAddress::where('vendor_id', $this->vendor->id)->value('id');

        $show = $this->actingAs($this->superAdmin, 'admin-api')
            ->getJson('/api/admin/v1/vendor-addresses/'.$addressId);

        $show->assertOk();
        $show->assertJsonPath('success', true);
    }

    // ------------------------------------------------------------------
    // Vendor-portal surface — payout account resolved-tenant store
    // ------------------------------------------------------------------

    /**
     * The portal no longer accepts `tenant_id` from the body — it is resolved
     * from the approved `X-Tenant-ID` workspace. A correct store succeeds.
     */
    public function test_vendor_portal_store_payout_account_resolves_tenant_from_header(): void
    {
        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->postJson('/api/vendor/v1/vendor-payout-accounts', [
                // tenant_id intentionally omitted from the body — Principle I/IV.
                'provider' => 'stripe',
                'external_account_reference' => 'acct_portal_1',
            ]);

        $response->assertStatus(201);
        $response->assertJsonPath('success', true);
    }

    /**
     * A portal payout-account list under the approved workspace returns 200
     * and includes the account tied to that workspace.
     */
    public function test_vendor_portal_payout_account_list_under_approved_workspace(): void
    {
        VendorPayoutAccount::create([
            'vendor_id' => $this->vendor->id,
            'tenant_id' => $this->tenant->id,
            'provider' => 'stripe',
            'external_account_reference' => 'acct_portal_list',
            'is_verified' => 0,
        ]);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->getJson('/api/vendor/v1/vendor-payout-accounts');

        $response->assertOk();
        $response->assertJsonPath('success', true);
    }

    // ------------------------------------------------------------------
    // Vendor-portal surface — address (approval-gated, vendor-scoped)
    // ------------------------------------------------------------------

    public function test_vendor_portal_address_store_succeeds_under_approved_workspace(): void
    {
        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->postJson('/api/vendor/v1/vendor-addresses', [
                'type' => 3,
                'line1' => 'Portal HQ',
            ]);

        $response->assertStatus(201);
    }

    // ------------------------------------------------------------------
    // Helper
    // ------------------------------------------------------------------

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
}
