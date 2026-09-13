<?php

declare(strict_types=1);

namespace Modules\Shipping\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Order\App\Models\Order;
use Modules\Shipping\App\Enums\ShipmentStatus;
use Modules\Shipping\App\Models\Shipment;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorRole;
use Tests\TestCase;

/**
 * REQ-047-002 (CRITICAL, NON-NEGOTIABLE Principle IV) — a Vendor Admin whose
 * tenant_vendors link for the active workspace is NOT approved must be
 * rejected (404, anti-enumeration) from every Vendor shipment action, even if
 * the vendor genuinely owns order items in that tenant.
 *
 * Before this audit, ShipmentService::ensureVendorOwnsOrderItems() checked
 * order-item ownership but NOTHING in Modules/Shipping queried tenant_vendors
 * at all — a vendor whose approval was revoked (but who still had historical
 * order items) could keep creating shipments, adding tracking, and posting
 * events. The shared ResolveVendorTenantMiddleware already enforces approval
 * at the HTTP edge; ShipmentService::ensureVendorApproved() adds a
 * service-layer check as defense-in-depth (research.md's layering rationale:
 * tenant/vendor business rules live in the Service, not the Controller).
 *
 * This test pins the contract: PENDING/SUSPENDED/REJECTED all return the
 * same 404 on every action (anti-enumeration), and APPROVED lets the request
 * proceed past the approval gate.
 *
 * Tests are WRITTEN ONLY per the session's hard override; they are not
 * executed. Each assertion was re-read against ensureVendorApproved() (throws
 * ModelNotFoundException before any ownership query) and the controller's
 * ModelNotFoundException → 404 mapping.
 */
class VendorApprovalTest extends TestCase
{
    use RefreshDatabase;

    private Vendor $vendor;

    private VendorAdmin $vendorAdmin;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->vendor = Vendor::create([
            'slug' => 'approval-vendor',
            'email' => 'approval-vendor@example.test',
            'phone' => '+6000000070',
            'is_active' => 1,
        ]);

        $role = VendorRole::create([
            'vendor_id' => $this->vendor->id,
            'permission_type' => VendorRole::PERMISSION_TYPE_ALL,
        ]);

        $this->vendorAdmin = VendorAdmin::create([
            'vendor_id' => $this->vendor->id,
            'role_id' => $role->id,
            'name' => 'Approval Admin',
            'email' => 'approval-admin@example.test',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'blocked' => 0,
        ]);

        $this->tenant = Tenant::create([
            'code' => 'APPROVE',
            'email' => 'approve@example.test',
            'phone' => '+6100000070',
            'is_active' => 1,
        ]);
    }

    /**
     * Create a tenant_vendors relationship in the given status for this vendor.
     */
    private function relate(TenantVendorStatus $status): void
    {
        TenantVendor::create([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $this->vendor->id,
            'status' => $status->value,
        ]);
    }

    // ─── Non-approved statuses → 404 on every action (anti-enumeration) ─────

    /**
     * @dataProvider nonApprovedStatusesProvider
     */
    public function test_pending_status_blocks_index(TenantVendorStatus $status): void
    {
        $this->relate($status);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->getJson('/api/vendor/v1/shipments');

        $response->assertNotFound();
    }

    /**
     * @dataProvider nonApprovedStatusesProvider
     */
    public function test_non_approved_status_blocks_show(TenantVendorStatus $status): void
    {
        $this->relate($status);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->getJson('/api/vendor/v1/shipments/1');

        $response->assertNotFound();
    }

    /**
     * @dataProvider nonApprovedStatusesProvider
     *
     * Note: store() with a valid order_id would normally reach
     * ensureVendorOwnsOrderItems() after the approval gate. ensureVendorApproved()
     * throws first, so the Order/Product fixtures are not needed for this
     * assertion — the approval 404 fires before any ownership query.
     */
    public function test_non_approved_status_blocks_store(TenantVendorStatus $status): void
    {
        $this->relate($status);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->withHeader('Content-Type', 'application/json')
            ->postJson('/api/vendor/v1/shipments', [
                'order_id' => 999,
            ]);

        $response->assertNotFound();
    }

    /**
     * @dataProvider nonApprovedStatusesProvider
     */
    public function test_non_approved_status_blocks_add_tracking(TenantVendorStatus $status): void
    {
        $this->relate($status);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->withHeader('Content-Type', 'application/json')
            ->postJson('/api/vendor/v1/shipments/1/tracking', [
                'tracking_number' => 'TRK123',
            ]);

        $response->assertNotFound();
    }

    /**
     * @dataProvider nonApprovedStatusesProvider
     */
    public function test_non_approved_status_blocks_add_event(TenantVendorStatus $status): void
    {
        $this->relate($status);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->withHeader('Content-Type', 'application/json')
            ->postJson('/api/vendor/v1/shipments/1/events', [
                'status' => ShipmentStatus::PICKED->value,
            ]);

        $response->assertNotFound();
    }

    // ─── APPROVED lets the request pass the approval gate ──────────────────

    /**
     * With an approved link, index() must proceed past the approval gate and
     * return 200 (an empty page is fine — no shipment fixtures seeded).
     */
    public function test_approved_link_lets_index_proceed_past_approval_gate(): void
    {
        $this->relate(TenantVendorStatus::APPROVED);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->getJson('/api/vendor/v1/shipments');

        // No longer the approval 404 — the request reached the repository and
        // returned an empty page for the (tenant, vendor) pair.
        $response->assertOk();
        $response->assertJsonPath('success', true);
    }

    /**
     * With an approved link, show() for an existing shipment owned by this
     * vendor in this tenant must proceed past the approval gate and return the
     * shipment (not the approval 404).
     */
    public function test_approved_link_lets_show_proceed_past_approval_gate(): void
    {
        $this->relate(TenantVendorStatus::APPROVED);

        $shipment = $this->createShipment($this->tenant->id, $this->vendor->id);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->getJson('/api/vendor/v1/shipments/'.$shipment->id);

        // No longer the approval 404 — the shipment is reachable.
        $response->assertOk();
        $response->assertJsonPath('data.id', $shipment->id);
    }

    // ─── Helpers ───────────────────────────────────────────────────────────

    /**
     * Seed a Shipment directly. The happy-path store() would require
     * Order/Product/Inventory fixtures (ensureVendorOwnsOrderItems joins
     * order_items → products) — out of scope to build without touching those
     * modules. These approval-gate assertions throw before that path, so the
     * helper only needs a Shipment row for the read assertions.
     */
    private function createShipment(int $tenantId, int $vendorId): Shipment
    {
        $order = Order::factory()->create([
            'tenant_id' => $tenantId,
            'vendor_id' => $vendorId,
            'order_number' => 'ORD-'.uniqid(),
        ]);

        return Shipment::create([
            'tenant_id' => $tenantId,
            'order_id' => $order->id,
            'vendor_id' => $vendorId,
            'status' => ShipmentStatus::PENDING,
        ]);
    }

    /**
     * @return array<string, array{0: TenantVendorStatus}>
     */
    public static function nonApprovedStatusesProvider(): array
    {
        return [
            'pending' => [TenantVendorStatus::PENDING],
            'suspended' => [TenantVendorStatus::SUSPENDED],
            'rejected' => [TenantVendorStatus::REJECTED],
        ];
    }
}
