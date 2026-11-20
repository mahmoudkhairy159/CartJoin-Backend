<?php

declare(strict_types=1);

namespace Modules\Vendor\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
            'vendor_id' => $this->vendor->id,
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
                'is_verified' => 1,
            ]);

        $response->assertStatus(201);
        $response->assertJsonPath('success', true);
        $this->assertDatabaseHas('vendor_payout_accounts', [
            'vendor_id' => $this->vendor->id,
            'tenant_id' => $this->tenant->id,
            'is_verified' => 0,
            'verification_version' => null,
        ]);
    }

    public function test_admin_store_duplicate_payout_account_returns_422(): void
    {
        $this->payoutAccount();

        $response = $this->actingAs($this->superAdmin, 'admin-api')
            ->postJson('/api/admin/v1/vendor-payout-accounts', [
                'vendor_id' => $this->vendor->id,
                'tenant_id' => $this->tenant->id,
                'provider' => 'paypal',
                'external_account_reference' => 'acct_sub_dup_2',
            ]);

        $response->assertStatus(422);
    }

    public function test_admin_verification_requires_a_current_review_and_is_replayable(): void
    {
        $account = $this->payoutAccount();
        $url = '/api/admin/v1/vendor-payout-accounts/'.$account->id.'/verify';

        $this->postJson($url)->assertUnauthorized();
        $this->actingAs($this->superAdmin, 'admin-api')->postJson($url)
            ->assertUnprocessable()->assertJsonValidationErrors(['destination_revision', 'evidence_reference']);

        $payload = [
            'destination_revision' => $account->destination_revision,
            'evidence_reference' => 'bank-ownership-review-001',
        ];
        $this->postJson($url, $payload)->assertOk();

        $verified = $account->refresh();
        self::assertTrue($verified->hasCurrentVerification());
        $version = $verified->verification_version;
        self::assertNotNull($version);
        $this->assertDatabaseHas('vendor_payout_account_verifications', [
            'version' => $version,
            'tenant_id' => $account->tenant_id,
            'vendor_id' => $account->vendor_id,
            'payout_account_id' => $account->id,
            'destination_revision' => $account->destination_revision,
            'verified_by_id' => $this->superAdmin->id,
        ]);

        $this->postJson($url, $payload)->assertOk();
        $this->postJson($url, array_replace($payload, ['evidence_reference' => 'different-review']))->assertConflict();
        self::assertSame($version, $account->refresh()->verification_version);
        $this->assertDatabaseCount('vendor_payout_account_verifications', 1);
    }

    public function test_admin_destination_edit_clears_verification_even_when_the_payload_preserves_it(): void
    {
        $account = $this->payoutAccount();
        $url = '/api/admin/v1/vendor-payout-accounts/'.$account->id;
        $review = [
            'destination_revision' => $account->destination_revision,
            'evidence_reference' => 'bank-ownership-review-002',
        ];
        $this->actingAs($this->superAdmin, 'admin-api')->postJson($url.'/verify', $review)->assertOk();
        $oldVersion = $account->refresh()->verification_version;

        $editorRole = Role::create([
            'permission_type' => Role::PERMISSION_TYPE_CUSTOM,
            'permissions' => ['vendor-payout-accounts.update'],
        ]);
        $editor = Admin::factory()->create(['role_id' => $editorRole->id, 'is_active' => 1]);

        $this->actingAs($editor, 'admin-api')->putJson($url, [
            'external_account_reference' => 'acct_changed_destination',
            'is_verified' => 1,
        ])->assertOk();
        $this->postJson($url.'/verify', $review)->assertForbidden();

        $account->refresh();
        self::assertSame('acct_changed_destination', $account->external_account_reference);
        self::assertFalse($account->hasCurrentVerification());
        self::assertSame($review['destination_revision'] + 1, $account->destination_revision);
        self::assertNull($account->verification_version);
        $this->assertDatabaseHas('vendor_payout_account_verifications', ['version' => $oldVersion]);

        $this->actingAs($this->superAdmin, 'admin-api')->postJson($url.'/verify', $review)->assertConflict();
        $review['destination_revision'] = $account->destination_revision;
        $review['evidence_reference'] = 'bank-ownership-recheck-002';
        $this->postJson($url.'/verify', $review)->assertOk();
        self::assertNotSame($oldVersion, $account->refresh()->verification_version);
    }

    public function test_changing_the_vendor_owner_revokes_the_active_verification(): void
    {
        $account = $this->payoutAccount();
        $nextVendor = Vendor::factory()->create();
        TenantVendor::create([
            'tenant_id' => $account->tenant_id,
            'vendor_id' => $nextVendor->id,
            'status' => TenantVendorStatus::APPROVED->value,
        ]);
        $url = '/api/admin/v1/vendor-payout-accounts/'.$account->id;
        $this->actingAs($this->superAdmin, 'admin-api')->postJson($url.'/verify', [
            'destination_revision' => $account->destination_revision,
            'evidence_reference' => 'bank-ownership-review-003',
        ])->assertOk();
        $priorRevision = $account->refresh()->destination_revision;

        $this->putJson($url, ['vendor_id' => $nextVendor->id])->assertOk();

        $account->refresh();
        self::assertSame($nextVendor->id, $account->vendor_id);
        self::assertFalse($account->hasCurrentVerification());
        self::assertNull($account->verification_version);
        self::assertSame($priorRevision + 1, $account->destination_revision);
        $this->assertDatabaseHas('vendor_payout_account_verifications', [
            'payout_account_id' => $account->id,
            'vendor_id' => $this->vendor->id,
            'destination_revision' => $priorRevision,
        ]);
    }

    public function test_legacy_flag_does_not_make_an_account_verified(): void
    {
        $account = $this->payoutAccount();
        DB::table('vendor_payout_accounts')->where('id', $account->id)->update(['is_verified' => 1]);

        $this->actingAs($this->superAdmin, 'admin-api')
            ->getJson('/api/admin/v1/vendor-payout-accounts/'.$account->id)
            ->assertOk()
            ->assertJsonPath('data.is_verified', false)
            ->assertJsonPath('data.destination_revision', 1)
            ->assertJsonPath('data.verified_at', null);

        $this->getJson('/api/admin/v1/vendor-payout-accounts?isVerified=1')
            ->assertOk()->assertJsonPath('data.pagination.total', 0);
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
        $this->payoutAccount();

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

    private function payoutAccount(): VendorPayoutAccount
    {
        return VendorPayoutAccount::create([
            'vendor_id' => $this->vendor->id,
            'tenant_id' => $this->tenant->id,
            'provider' => 'stripe',
            'external_account_reference' => 'acct_sub_original',
        ])->refresh();
    }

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
