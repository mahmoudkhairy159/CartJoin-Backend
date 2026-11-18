<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Order\App\Models\Order;
use Modules\Shipping\App\Enums\ShipmentStatus;
use Modules\Shipping\App\Models\Shipment;
use Modules\ShippingProvider\App\Models\ShipmentLabel;
use Modules\ShippingProvider\App\Models\ShippingProvider;
use Modules\ShippingProvider\App\Models\TenantShippingProvider;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorRole;
use Tests\TestCase;

/**
 * REQ-048-001 (HIGH, Principle I + IV) — Vendor-portal label purchase.
 *
 * Before this audit, Modules/ShippingProvider/routes/vendor-api.php was empty
 * (`<?php` only): no Vendor controller, no route, no vendor-scoped label path.
 * Only the Tenant surface could create labels. This test pins the new surface:
 *   1. 401 unauthenticated on both routes.
 *   2. 404 (anti-enumeration) when X-Tenant-ID is missing/non-numeric
 *      (ResolveVendorTenantMiddleware, mounted in RouteServiceProvider).
 *   3. 404 when the tenant_vendors link is not approved.
 *   4. 404 when the shipment belongs to another vendor/tenant.
 *   5. 403 when vendor_label_purchase_enabled is off (the policy gate — a
 *      deliberate Tenant-Admin decision, distinct from a missing resource).
 *
 * Tests are WRITTEN ONLY per the session's standing rule; NOT executed. Each
 * assertion was re-read against ShipmentLabelService (ensureVendorApproved →
 * ensureVendorOwnsShipment → ensureVendorLabelPurchaseEnabled ordering), the
 * Vendor controller's null-guards + exception→status mapping, and the
 * middleware's 404 shape.
 */
class VendorShipmentLabelTest extends TestCase
{
    use RefreshDatabase;

    private Vendor $vendor;

    private VendorAdmin $vendorAdmin;

    private Tenant $tenant;

    private ShippingProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->vendor = Vendor::create([
            'slug' => 'sprovc-vendor',
            'email' => 'sprovc-vendor@example.test',
            'phone' => '+6000000080',
            'is_active' => 1,
        ]);

        $role = VendorRole::create([
            'vendor_id' => $this->vendor->id,
            'permission_type' => VendorRole::PERMISSION_TYPE_ALL,
        ]);

        $this->vendorAdmin = VendorAdmin::create([
            'vendor_id' => $this->vendor->id,
            'role_id' => $role->id,
            'name' => 'ShippingProvider Vendor Admin',
            'email' => 'sprovc-admin@example.test',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'blocked' => 0,
        ]);

        $this->tenant = Tenant::create([
            'code' => 'SPROVC',
            'email' => 'sprovc@example.test',
            'phone' => '+6100000080',
            'is_active' => 1,
        ]);

        $this->provider = ShippingProvider::create([
            'code' => 'manual-test',
            'name' => 'Manual Test Carrier',
            'status' => 1,
            'supports_labels' => 1,
            'supports_tracking' => 1,
        ]);
    }

    /**
     * Approve the vendor for the tenant + enable the provider for the tenant.
     */
    private function enableProviderForTenant(int $tenantId, int $providerId, bool $vendorPurchase = false): TenantShippingProvider
    {
        TenantVendor::create([
            'tenant_id' => $tenantId,
            'vendor_id' => $this->vendor->id,
            'status' => TenantVendorStatus::APPROVED->value,
        ]);

        return TenantShippingProvider::create([
            'tenant_id' => $tenantId,
            'provider_id' => $providerId,
            'is_active' => 1,
            'vendor_label_purchase_enabled' => $vendorPurchase ? 1 : 0,
        ]);
    }

    /**
     * Seed a Shipment owned by this vendor in this tenant. Avoids the full
     * Order/Product/Inventory write path (those modules are out of scope) —
     * a bare shipments row is enough for the read/validation assertions here.
     */
    private function createVendorShipment(int $tenantId, int $vendorId): Shipment
    {
        // Insert a minimal orders row so the shipment's order soft-ref resolves;
        // A raw insert has to satisfy every NOT NULL column on `orders`
        // (currency_id, payable_total, ...); the factory already does.
        $orderId = (int) Order::factory()->create(['tenant_id' => $tenantId])->id;

        return Shipment::create([
            'tenant_id' => $tenantId,
            'order_id' => $orderId,
            'vendor_id' => $vendorId,
            'status' => ShipmentStatus::PENDING,
        ]);
    }

    // ─── Authentication + middleware edge ───────────────────────────────────

    public function test_unauthenticated_index_returns_401(): void
    {
        $this->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->getJson('/api/vendor/v1/shipments/1/labels')
            ->assertUnauthorized();
    }

    public function test_unauthenticated_store_returns_401(): void
    {
        $this->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->postJson('/api/vendor/v1/shipments/1/labels')
            ->assertUnauthorized();
    }

    public function test_missing_tenant_header_returns_404_envelope(): void
    {
        $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->getJson('/api/vendor/v1/shipments/1/labels')
            ->assertNotFound()
            ->assertJsonPath('statusCode', 404)
            ->assertJsonPath('success', false);
    }

    public function test_non_numeric_tenant_header_returns_404(): void
    {
        $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', 'nope')
            ->getJson('/api/vendor/v1/shipments/1/labels')
            ->assertNotFound();
    }

    // ─── Approval + ownership (404, anti-enumeration) ───────────────────────

    public function test_unapproved_relationship_returns_404(): void
    {
        // No TenantVendor row at all.
        $shipment = $this->createVendorShipment($this->tenant->id, $this->vendor->id);

        $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->getJson('/api/vendor/v1/shipments/'.$shipment->id.'/labels')
            ->assertNotFound();
    }

    public function test_cross_vendor_shipment_returns_404(): void
    {
        $this->enableProviderForTenant($this->tenant->id, $this->provider->id);

        // A shipment owned by a DIFFERENT vendor in the same tenant.
        $otherVendor = Vendor::create([
            'slug' => 'other-vendor',
            'email' => 'other@example.test',
            'phone' => '+6000000081',
            'is_active' => 1,
        ]);
        $shipment = $this->createVendorShipment($this->tenant->id, $otherVendor->id);

        $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->getJson('/api/vendor/v1/shipments/'.$shipment->id.'/labels')
            ->assertNotFound();
    }

    // ─── Policy gate (403) ──────────────────────────────────────────────────

    public function test_store_returns_403_when_vendor_purchase_disabled(): void
    {
        // Approved + provider enabled, but vendor_label_purchase_enabled = 0
        // (the default). The vendor owns the shipment.
        $this->enableProviderForTenant($this->tenant->id, $this->provider->id, false);
        $shipment = $this->createVendorShipment($this->tenant->id, $this->vendor->id);

        $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->withHeader('Content-Type', 'application/json')
            ->postJson('/api/vendor/v1/shipments/'.$shipment->id.'/labels', [
                'provider_id' => $this->provider->id,
            ])
            ->assertStatus(403);
    }

    // ─── Approved + enabled: index is reachable ─────────────────────────────

    public function test_index_returns_200_when_approved_and_shipment_owned(): void
    {
        $this->enableProviderForTenant($this->tenant->id, $this->provider->id, true);
        $shipment = $this->createVendorShipment($this->tenant->id, $this->vendor->id);

        // Seed an existing label for the shipment so the list is non-empty.
        ShipmentLabel::create([
            'tenant_id' => $this->tenant->id,
            'shipment_id' => $shipment->id,
            'provider_id' => $this->provider->id,
            'tracking_number' => 'TRK999',
        ]);

        $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->getJson('/api/vendor/v1/shipments/'.$shipment->id.'/labels')
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    // ─── Validation ─────────────────────────────────────────────────────────

    public function test_provider_lookup_requires_owned_shipment_and_vendor_purchase_opt_in(): void
    {
        $binding = $this->enableProviderForTenant($this->tenant->id, $this->provider->id, true);
        $shipment = $this->createVendorShipment($this->tenant->id, $this->vendor->id);
        $this->actingAs($this->vendorAdmin, 'vendor-api')->withHeader('X-Tenant-ID', (string) $this->tenant->id);
        $url = '/api/vendor/v1/shipments/'.$shipment->id.'/labels/providers';
        $this->getJson($url)->assertOk()->assertJsonPath('data.0.id', $this->provider->id)->assertJsonPath('data.0.label_mode', 'manual');
        $binding->update(['vendor_label_purchase_enabled' => 0]);
        $this->getJson($url)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/vendor/v1/shipments/999999/labels/providers')->assertNotFound();
    }

    public function test_store_with_missing_provider_id_returns_422(): void
    {
        $this->enableProviderForTenant($this->tenant->id, $this->provider->id, true);
        $shipment = $this->createVendorShipment($this->tenant->id, $this->vendor->id);

        $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->withHeader('Content-Type', 'application/json')
            ->postJson('/api/vendor/v1/shipments/'.$shipment->id.'/labels', [])
            ->assertStatus(422);
    }
}
