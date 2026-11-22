<?php

declare(strict_types=1);

namespace Modules\Settings\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Modules\Vendor\App\Models\VendorPayoutAccount;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorRole;
use Tests\TestCase;

/**
 * REQ-032-004 — vendor-facing, read-only commercial terms, dual-scoped by the
 * reused ResolveVendorTenantMiddleware (specs/030-vendor-audit).
 */
class VendorSettingsControllerTest extends TestCase
{
    use RefreshDatabase;

    private Vendor $vendor;

    private VendorAdmin $vendorAdmin;

    private Tenant $tenantA;

    private Tenant $tenantB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->vendor = Vendor::create([
            'slug' => 'settings-vendor',
            'email' => 'settings-vendor@example.test',
            'phone' => '+5000000001',
            'is_active' => 1,
        ]);

        $role = VendorRole::create([
            'vendor_id' => $this->vendor->id,
            'permission_type' => VendorRole::PERMISSION_TYPE_ALL,
        ]);

        $this->vendorAdmin = VendorAdmin::create([
            'vendor_id' => $this->vendor->id,
            'role_id' => $role->id,
            'name' => 'Settings Vendor Admin',
            'email' => 'settings-vendor-admin@example.test',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'blocked' => 0,
        ]);

        $this->tenantA = Tenant::create([
            'code' => 'VSET_A',
            'email' => 'vset-a@example.test',
            'phone' => '+5100000001',
            'is_active' => 1,
        ]);

        $this->tenantB = Tenant::create([
            'code' => 'VSET_B',
            'email' => 'vset-b@example.test',
            'phone' => '+5100000002',
            'is_active' => 1,
        ]);
    }

    private function relate(Tenant $tenant, TenantVendorStatus $status, string $commission = '12.50'): void
    {
        TenantVendor::create([
            'tenant_id' => $tenant->id,
            'vendor_id' => $this->vendor->id,
            'status' => $status->value,
            'commission_percentage' => $commission,
        ]);
    }

    public function test_approved_workspace_returns_its_own_terms(): void
    {
        $this->relate($this->tenantA, TenantVendorStatus::APPROVED, '12.50');

        VendorPayoutAccount::create([
            'vendor_id' => $this->vendor->id,
            'tenant_id' => $this->tenantA->id,
            'provider' => 'stripe',
            'external_account_reference' => 'acct_A',
            'is_verified' => 1,
        ]);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/settings/tenant-context');

        $response->assertOk();
        $response->assertJsonPath('data.tenant_id', $this->tenantA->id);
        $response->assertJsonPath('data.vendor_id', $this->vendor->id);
        $response->assertJsonPath('data.commission_percentage', '12.50');
        $response->assertJsonPath('data.payout_accounts.0.provider', 'stripe');
        $response->assertJsonPath('data.payout_accounts.0.external_account_reference', '****ct_A');
        $response->assertJsonPath('data.payout_accounts.0.external_account_reference_masked', '****ct_A');
        $this->assertStringNotContainsString('acct_A', $response->getContent());
        $response->assertJsonPath('data.tenant_terms.return_window_days', 14);
    }

    /**
     * The same vendor sees DIFFERENT terms per workspace — the multi-tenant
     * vendor scenario from documentation/modules/settings.md.
     */
    public function test_terms_differ_per_workspace(): void
    {
        $this->relate($this->tenantA, TenantVendorStatus::APPROVED, '12.50');
        $this->relate($this->tenantB, TenantVendorStatus::APPROVED, '30.00');

        $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/settings/tenant-context')
            ->assertJsonPath('data.commission_percentage', '12.50');

        $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantB->id)
            ->getJson('/api/vendor/v1/settings/tenant-context')
            ->assertJsonPath('data.commission_percentage', '30.00');
    }

    /**
     * A payout account belonging to another workspace must not appear.
     */
    public function test_cross_workspace_payout_account_is_invisible(): void
    {
        $this->relate($this->tenantA, TenantVendorStatus::APPROVED);
        $this->relate($this->tenantB, TenantVendorStatus::APPROVED);

        VendorPayoutAccount::create([
            'vendor_id' => $this->vendor->id,
            'tenant_id' => $this->tenantB->id,
            'provider' => 'paypal',
            'external_account_reference' => 'acct_B',
            'is_verified' => 1,
        ]);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/settings/tenant-context');

        $response->assertOk();
        $this->assertSame([], $response->json('data.payout_accounts'));
    }

    public function test_missing_tenant_header_returns_404(): void
    {
        $this->relate($this->tenantA, TenantVendorStatus::APPROVED);

        $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->getJson('/api/vendor/v1/settings/tenant-context')
            ->assertNotFound();
    }

    /**
     * Non-approved statuses are indistinguishable from "no relationship" —
     * anti-enumeration parity, enforced by the reused middleware.
     */
    public function test_non_approved_workspace_returns_404(): void
    {
        foreach ([TenantVendorStatus::PENDING, TenantVendorStatus::SUSPENDED, TenantVendorStatus::REJECTED] as $status) {
            TenantVendor::where('vendor_id', $this->vendor->id)->delete();
            $this->relate($this->tenantA, $status);

            $this->actingAs($this->vendorAdmin, 'vendor-api')
                ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
                ->getJson('/api/vendor/v1/settings/tenant-context')
                ->assertNotFound();
        }
    }

    public function test_workspace_with_no_relationship_returns_404(): void
    {
        $this->relate($this->tenantA, TenantVendorStatus::APPROVED);

        $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantB->id)
            ->getJson('/api/vendor/v1/settings/tenant-context')
            ->assertNotFound();
    }

    public function test_unauthenticated_request_is_rejected(): void
    {
        $this->relate($this->tenantA, TenantVendorStatus::APPROVED);

        $this->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/settings/tenant-context')
            ->assertUnauthorized();
    }

    /**
     * REQ-032-004 is explicitly read-only: no write route may exist on this
     * surface. Asserting the absence stops one being added by accident.
     */
    public function test_no_write_route_exists_on_the_vendor_surface(): void
    {
        $writeRoutes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->uri(), 'api/vendor/v1/settings'))
            ->reject(fn ($route) => $route->methods() === ['GET', 'HEAD']);

        $this->assertTrue($writeRoutes->isEmpty(), 'The vendor settings surface must be read-only.');
    }
}
