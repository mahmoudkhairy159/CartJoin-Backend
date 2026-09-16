<?php

declare(strict_types=1);

namespace Modules\Vendor\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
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
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.tenant.id', $tenantA->id);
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
            ->getJson('/api/vendor/v1/tenant-workspaces');

        $response->assertOk();
        $response->assertJsonCount(0, 'data');
    }

    public function test_requires_authentication(): void
    {
        $response = $this->getJson('/api/vendor/v1/tenant-workspaces');

        $response->assertUnauthorized();
    }
}
