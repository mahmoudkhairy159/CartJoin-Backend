<?php

declare(strict_types=1);

namespace Modules\Vendor\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Settings\App\Contracts\VendorTenantSettingServiceInterface;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorRole;
use Tests\TestCase;

/**
 * `GET /api/vendor/v1/tenant-workspaces` — vendor-portal tenant-workspace
 * discovery. Confirms:
 *   1. It works with only a valid JWT and NO `X-Tenant-ID` header (it is the
 *      endpoint that tells the frontend which header value it may send).
 *   2. Only `approved` `tenant_vendors` rows for the caller's own vendor are
 *      returned — pending/suspended/rejected relationships, and rows
 *      belonging to a different vendor, are never leaked.
 */
class TenantWorkspacesEndpointTest extends TestCase
{
    use RefreshDatabase;

    private Vendor $vendor;

    private VendorAdmin $vendorAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->vendor = Vendor::create([
            'slug' => 'workspace-vendor',
            'email' => 'workspace-vendor@example.test',
            'phone' => '+1000000300',
            'is_active' => 1,
        ]);

        $role = VendorRole::create([
            'vendor_id' => $this->vendor->id,
            'permission_type' => VendorRole::PERMISSION_TYPE_ALL,
        ]);

        $this->vendorAdmin = VendorAdmin::create([
            'vendor_id' => $this->vendor->id,
            'role_id' => $role->id,
            'name' => 'Workspace Admin',
            'email' => 'workspace-admin@example.test',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'blocked' => 0,
        ]);
    }

    private function relate(Vendor $vendor, int $tenantId, TenantVendorStatus $status): void
    {
        TenantVendor::create([
            'tenant_id' => $tenantId,
            'vendor_id' => $vendor->id,
            'status' => $status->value,
        ]);
    }

    public function test_vendor_read_query_workspace_selection_accepts_only_approved_ids_and_valid_pages(): void
    {
        $tenant = Tenant::factory()->create();
        $pending = Tenant::factory()->create();
        $this->relate($this->vendor, $tenant->id, TenantVendorStatus::APPROVED);
        $this->relate($this->vendor, $pending->id, TenantVendorStatus::PENDING);
        $url = '/api/vendor/v1/tenant-workspaces';
        $this->actingAs($this->vendorAdmin, 'vendor-api');
        $this->getJson($url.'?selected_tenant_id[]=5&per_page=-1')->assertUnprocessable()
            ->assertJsonValidationErrors(['selected_tenant_id', 'per_page']);
        $this->getJson($url.'?selectedTenantId='.$tenant->id.'&perPage=2')->assertOk()
            ->assertJsonPath('data.pagination.per_page', 2)->assertJsonPath('data.selected_workspace.tenant.id', $tenant->id);
        $this->getJson($url.'?selected_tenant_id='.$pending->id)->assertOk()->assertJsonPath('data.selected_workspace', null);
    }

    public function test_returns_only_approved_workspaces_without_a_tenant_header(): void
    {
        $tenantA = Tenant::create(['code' => 'WS_A', 'email' => 'ws-a@example.test', 'phone' => '+1000000301', 'is_active' => 1]);
        $tenantB = Tenant::create(['code' => 'WS_B', 'email' => 'ws-b@example.test', 'phone' => '+1000000302', 'is_active' => 1]);
        $tenantC = Tenant::create(['code' => 'WS_C', 'email' => 'ws-c@example.test', 'phone' => '+1000000303', 'is_active' => 1]);

        $this->relate($this->vendor, $tenantA->id, TenantVendorStatus::APPROVED);
        $this->relate($this->vendor, $tenantB->id, TenantVendorStatus::PENDING);
        $this->relate($this->vendor, $tenantC->id, TenantVendorStatus::SUSPENDED);

        // No X-Tenant-ID header at all — must still succeed.
        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->getJson('/api/vendor/v1/tenant-workspaces');

        $response->assertOk();
        $response->assertJsonPath('success', true);
        $response->assertJsonCount(1, 'data.data');
        $response->assertJsonPath('data.data.0.tenant.id', $tenantA->id);
        $response->assertJsonPath('data.pagination.total', 1);
    }

    public function test_does_not_leak_another_vendors_approved_workspace(): void
    {
        $otherVendor = Vendor::create([
            'slug' => 'other-workspace-vendor',
            'email' => 'other-workspace-vendor@example.test',
            'phone' => '+1000000304',
            'is_active' => 1,
        ]);
        $tenantA = Tenant::create(['code' => 'WS_D', 'email' => 'ws-d@example.test', 'phone' => '+1000000305', 'is_active' => 1]);

        $this->relate($otherVendor, $tenantA->id, TenantVendorStatus::APPROVED);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->getJson("/api/vendor/v1/tenant-workspaces?selected_tenant_id={$tenantA->id}");

        $response->assertOk();
        $response->assertJsonCount(0, 'data.data');
        $response->assertJsonPath('data.selected_workspace', null);
    }

    public function test_resolves_an_approved_selection_outside_the_requested_page(): void
    {
        $first = Tenant::create(['code' => 'WS_E', 'email' => 'ws-e@example.test', 'phone' => '+1000000306', 'is_active' => 1]);
        $second = Tenant::create(['code' => 'WS_F', 'email' => 'ws-f@example.test', 'phone' => '+1000000307', 'is_active' => 1]);
        $this->relate($this->vendor, $first->id, TenantVendorStatus::APPROVED);
        $this->relate($this->vendor, $second->id, TenantVendorStatus::APPROVED);

        $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->getJson("/api/vendor/v1/tenant-workspaces?per_page=1&selected_tenant_id={$second->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.tenant.id', $first->id)
            ->assertJsonPath('data.selected_workspace.tenant.id', $second->id)
            ->assertJsonPath('data.pagination.last_page', 2);
    }

    public function test_requires_authentication(): void
    {
        $response = $this->getJson('/api/vendor/v1/tenant-workspaces');

        $response->assertUnauthorized();
    }

    public function test_approved_links_to_inactive_or_archived_tenants_cannot_be_listed_or_selected(): void
    {
        $active = Tenant::factory()->create();
        $inactive = Tenant::factory()->create(['is_active' => 0]);
        $archived = Tenant::factory()->create(['archived_at' => now(), 'is_active' => 1]);
        foreach ([$inactive, $archived, $active] as $tenant) {
            $this->relate($this->vendor, $tenant->id, TenantVendorStatus::APPROVED);
        }

        $this->actingAs($this->vendorAdmin, 'vendor-api');
        foreach ([$inactive, $archived] as $unavailable) {
            $this->getJson('/api/vendor/v1/tenant-workspaces?per_page=1&selected_tenant_id='.$unavailable->id)
                ->assertOk()
                ->assertJsonPath('data.pagination.total', 1)
                ->assertJsonPath('data.data.0.tenant.id', $active->id)
                ->assertJsonPath('data.selected_workspace', null);
        }
    }

    public function test_approved_links_do_not_disclose_workspace_terms_after_the_tenant_closes(): void
    {
        $tenant = Tenant::factory()->create();
        $this->relate($this->vendor, $tenant->id, TenantVendorStatus::APPROVED);
        $terms = app(VendorTenantSettingServiceInterface::class);
        $this->assertSame($tenant->id, $terms->termsFor($this->vendor->id, $tenant->id)['tenant_id']);

        $tenant->update(['is_active' => 0]);
        $this->assertNull($terms->termsFor($this->vendor->id, $tenant->id));

        $tenant->forceFill(['is_active' => 1, 'archived_at' => now()])->save();
        $this->assertNull($terms->termsFor($this->vendor->id, $tenant->id));
    }
}
