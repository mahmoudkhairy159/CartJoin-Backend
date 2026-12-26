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
 * REQ-047-001 (CRITICAL, NON-NEGOTIABLE Principle I) — the Vendor shipment
 * surface must resolve the active tenant workspace from the request's
 * X-Tenant-ID header (validated by the shared ResolveVendorTenantMiddleware),
 * never from a nonexistent VendorAdmin.tenant_id column.
 *
 * Before this audit, Vendor/ShipmentController resolved tenant_id via the
 * shared App\Traits\ResolvesTenantContext trait, which read
 * Auth::guard('vendor-api')->user()->tenant_id — an attribute that does not
 * exist on VendorAdmin. (int) null === 0, so every Vendor Shipping request
 * scoped to tenant 0: index returned an empty page, show/addTracking/addEvent
 * 404'd on rows the vendor genuinely owned, and store 404'd inside
 * ensureVendorOwnsOrderItems(). The entire Vendor surface was non-functional.
 *
 * This test pins the enforced contract:
 *   1. 401 on all five routes without authentication.
 *   2. 404 (anti-enumeration envelope) when X-Tenant-ID is missing.
 *   3. 404 when X-Tenant-ID is non-numeric.
 *   4. With an approved link + valid header, index returns only that tenant's
 *      shipments for that vendor; a cross-tenant shipment 404s on show.
 *   5. 422 validation on store with a missing order_id.
 *   6. 422 validation on addEvent with a non-integer / out-of-enum status
 *      (the §6.1 regression test — the endpoint previously accepted any
 *      free-form string and 500'd when it hit the Shipment status enum cast).
 *
 * Tests are WRITTEN ONLY per the session's hard override; they are not
 * executed. Each assertion was re-read against the implementation it
 * exercises (controller null-guards, middleware 404 shape, request rules,
 * ShipmentEvent status cast).
 */
class VendorShipmentControllerTest extends TestCase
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
            'slug' => 'shipping-dual-vendor',
            'email' => 'shipping-dual@example.test',
            'phone' => '+6000000050',
            'is_active' => 1,
        ]);

        // permission_type = all grants every vendorPermission: key so the test
        // isolates the dual-scope concern from RBAC (Brand test precedent).
        $role = VendorRole::create([
            'vendor_id' => $this->vendor->id,
            'permission_type' => VendorRole::PERMISSION_TYPE_ALL,
        ]);

        $this->vendorAdmin = VendorAdmin::create([
            'vendor_id' => $this->vendor->id,
            'role_id' => $role->id,
            'name' => 'Shipping Dual Scope Admin',
            'email' => 'shipping-dual-admin@example.test',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'blocked' => 0,
        ]);

        $this->tenantA = Tenant::create([
            'code' => 'SDUAL_A',
            'email' => 'sdual-a@example.test',
            'phone' => '+6100000051',
            'is_active' => 1,
        ]);

        $this->tenantB = Tenant::create([
            'code' => 'SDUAL_B',
            'email' => 'sdual-b@example.test',
            'phone' => '+6100000052',
            'is_active' => 1,
        ]);
    }

    /**
     * Create an approved tenant_vendors relationship for the given tenant.
     */
    private function approve(int $tenantId): void
    {
        TenantVendor::create([
            'tenant_id' => $tenantId,
            'vendor_id' => $this->vendor->id,
            'status' => TenantVendorStatus::APPROVED->value,
        ]);
    }

    // ─── Authentication gate ───────────────────────────────────────────────

    #[\PHPUnit\Framework\Attributes\DataProvider('fiveRoutesProvider')]
    public function test_unauthenticated_request_returns_401_on_all_five_routes(string $method, string $uriTemplate): void
    {
        $uri = str_replace('{id}', '1', $uriTemplate);

        $this->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->{$method}($uri)
            ->assertUnauthorized();
    }

    // ─── Anti-enumeration: missing / invalid X-Tenant-ID → 404 ─────────────

    public function test_missing_tenant_header_returns_404_with_envelope(): void
    {
        $this->approve($this->tenantA->id);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->getJson('/api/vendor/v1/shipments');

        $response->assertNotFound();
        // The middleware's anti-enumeration envelope — assert the shape, not
        // just the status, so a future change to a 422 or a leaked reason is
        // caught.
        $response->assertJsonPath('statusCode', 404);
        $response->assertJsonPath('success', false);
    }

    public function test_non_numeric_tenant_header_returns_404(): void
    {
        $this->approve($this->tenantA->id);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', 'not-a-tenant')
            ->getJson('/api/vendor/v1/shipments');

        $response->assertNotFound();
    }

    // ─── Approved workspace scopes index/show correctly ────────────────────

    public function test_vendor_shipment_filters_require_a_workspace_before_validation_and_retain_dual_scope(): void
    {
        $url = '/api/vendor/v1/shipments';
        $invalid = '?status[]=1&orderId=0&attention_only=maybe&page=0';
        $this->actingAs($this->vendorAdmin, 'vendor-api');
        $this->getJson($url.$invalid)->assertNotFound();
        $this->approve($this->tenantA->id);
        $shipment = $this->createShipment($this->tenantA->id, $this->vendor->id);
        $this->createShipment($this->tenantA->id, $this->vendor->id);
        $this->withHeader('X-Tenant-ID', (string) $this->tenantA->id);
        $this->getJson($url.$invalid)->assertUnprocessable()->assertJsonPath('success', false)
            ->assertJsonPath('statusCode', 422)->assertJsonValidationErrors(['status', 'orderId', 'attentionOnly', 'page']);
        $this->getJson($url.'?order_id='.$shipment->order_id.'&status=1&attentionOnly=false&tenantId='.$this->tenantB->id.'&vendorId=999999')
            ->assertOk()->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.data.0.id', $shipment->id);
    }

    public function test_vendor_shipment_list_and_detail_reject_a_mismatched_parent_order(): void
    {
        $this->approve($this->tenantA->id);
        $valid = $this->createShipment($this->tenantA->id, $this->vendor->id);
        $wrongOrder = $this->createShipment($this->tenantA->id, $this->vendor->id);
        Order::query()->whereKey($wrongOrder->order_id)->update(['vendor_id' => null]);
        $this->actingAs($this->vendorAdmin, 'vendor-api')->withHeader('X-Tenant-ID', (string) $this->tenantA->id);
        $this->getJson('/api/vendor/v1/shipments')->assertOk()->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.data.0.id', $valid->id);
        $this->getJson('/api/vendor/v1/shipments/'.$wrongOrder->id)->assertNotFound();
        $this->getJson('/api/vendor/v1/shipments/'.$valid->id)->assertOk();
    }

    public function test_approved_workspace_index_returns_only_that_tenant_shipments(): void
    {
        $this->approve($this->tenantA->id);
        $this->approve($this->tenantB->id);

        // Seed a Shipment for this vendor in tenant A, and one in tenant B.
        // Direct Shipment::create() avoids the Order/Product/Inventory write
        // path (those modules are out of scope — see §8 caution).
        $shipmentA = $this->createShipment($this->tenantA->id, $this->vendor->id);
        $shipmentB = $this->createShipment($this->tenantB->id, $this->vendor->id);

        // Active workspace is Tenant A — only $shipmentA must appear.
        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/shipments');

        $response->assertOk();
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('data.data.0.id', $shipmentA->id);
        $response->assertJsonMissing(['id' => $shipmentB->id]);
    }

    public function test_cross_workspace_shipment_show_returns_404(): void
    {
        $this->approve($this->tenantA->id);
        $this->approve($this->tenantB->id);

        // A shipment belonging to tenant B's workspace.
        $shipmentB = $this->createShipment($this->tenantB->id, $this->vendor->id);

        // Active workspace is Tenant A — the tenant B shipment must 404.
        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/shipments/'.$shipmentB->id);

        $response->assertNotFound();
    }

    // ─── Validation (422) ──────────────────────────────────────────────────

    public function test_store_with_missing_order_id_returns_422(): void
    {
        $this->approve($this->tenantA->id);

        // store() validates order_id via StoreVendorShipmentRequest before any
        // service call; the missing field must 422, never reach the service.
        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->withHeader('Content-Type', 'application/json')
            ->postJson('/api/vendor/v1/shipments', [
                'carrier' => 'Aramex',
            ]);

        $response->assertStatus(422);
    }

    /**
     * §6.1 regression test: shipment_events.status was a free-form string
     * validated as 'string|max:255' and assigned onto Shipment::$status (an
     * int-backed enum cast), raising an uncaught TypeError (raw 500) on any
     * realistic status slug. Now it is validated as integer +
     * Rule::in(ShipmentStatus::values()), so a slug must 422.
     */
    public function test_add_event_with_non_integer_status_returns_422(): void
    {
        $this->approve($this->tenantA->id);

        $shipment = $this->createShipment($this->tenantA->id, $this->vendor->id);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->withHeader('Content-Type', 'application/json')
            ->postJson('/api/vendor/v1/shipments/'.$shipment->id.'/events', [
                'status' => 'delivered',
                'description' => 'package dropped',
            ]);

        $response->assertStatus(422);
    }

    public function test_add_event_with_out_of_enum_integer_status_returns_422(): void
    {
        $this->approve($this->tenantA->id);

        $shipment = $this->createShipment($this->tenantA->id, $this->vendor->id);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->withHeader('Content-Type', 'application/json')
            ->postJson('/api/vendor/v1/shipments/'.$shipment->id.'/events', [
                'status' => 999,
            ]);

        $response->assertStatus(422);
    }

    // ─── Helpers ───────────────────────────────────────────────────────────

    /**
     * Seed a Shipment directly. A real Order row is created so the soft-ref
     * order relation resolves, but no order_items/products are seeded — these
     * tests exercise read/validation paths that never call
     * ensureVendorOwnsOrderItems() (the 401s, the middleware 404s, index/show,
     * and the validation 422s which fail before the service runs).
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
     * @return array<string, array{0: string, 1: string}>
     */
    public static function fiveRoutesProvider(): array
    {
        return [
            'index' => ['get', '/api/vendor/v1/shipments'],
            'show' => ['get', '/api/vendor/v1/shipments/{id}'],
            'store' => ['post', '/api/vendor/v1/shipments'],
            'addTracking' => ['post', '/api/vendor/v1/shipments/{id}/tracking'],
            'addEvent' => ['post', '/api/vendor/v1/shipments/{id}/events'],
        ];
    }
}
