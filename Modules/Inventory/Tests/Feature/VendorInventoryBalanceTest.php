<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Feature;

use Modules\Product\App\Models\ProductVariant;
use Modules\Product\App\Models\Product;
use Modules\Inventory\App\Enums\InventoryLocationType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Inventory\App\Models\InventoryAdjustment;
use Modules\Inventory\App\Models\InventoryAdjustmentItem;
use Modules\Inventory\App\Models\InventoryBalance;
use Modules\Inventory\App\Models\InventoryLocation;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorRole;
use Tests\TestCase;

/**
 * REQ-049-001 (HIGH, Principle I) — Vendor balance listing must be tenant-scoped.
 * REQ-049-002 (LOW, Principle I) — Vendor adjustment must not use dead fallback.
 *
 * Before this audit, Vendor/InventoryBalanceController::index() merged only
 * vendor_id into the filter array, never tenant_id. A vendor admin approved
 * onto Tenant A and Tenant B would see balances from both tenants in a single
 * response (business-sensitive stock levels leaked). This is a Principle I
 * violation: cross-tenant resource visibility returns 404, not enumeration.
 *
 * After mounting ResolveVendorTenantMiddleware on the vendor-api route group
 * and wiring tenantId into the filter, the balance listing is dual-scoped
 * (vendor_id + tenant_id), and each request resolves the active tenant from
 * the X-Tenant-ID header.
 *
 * Similarly, Vendor/InventoryAdjustmentController::store() previously had
 * a dead `?? Auth::guard('vendor-api')->user()->tenant_id` fallback — now
 * removed after 047's ResolvesTenantContext fix landed.
 *
 * Tests are WRITTEN ONLY; not executed (hard override). Every assertion was
 * re-read against the implementation it exercises (middleware merge, filter
 * wiring, null-guard before service call, ownership validation).
 */
class VendorInventoryBalanceTest extends TestCase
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
            'slug' => 'inventory-dual-vendor',
            'email' => 'inventory-dual@example.test',
            'phone' => '+6000000050',
            'is_active' => 1,
        ]);

        $role = VendorRole::create([
            'vendor_id' => $this->vendor->id,
            'permission_type' => VendorRole::PERMISSION_TYPE_ALL,
        ]);

        $this->vendorAdmin = VendorAdmin::create([
            'vendor_id' => $this->vendor->id,
            'role_id' => $role->id,
            'name' => 'Inventory Dual Scope Admin',
            'email' => 'inventory-dual-admin@example.test',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'blocked' => 0,
        ]);

        $this->tenantA = Tenant::create([
            'code' => 'IDUAL_A',
            'email' => 'idual-a@example.test',
            'phone' => '+6100000051',
            'is_active' => 1,
        ]);

        $this->tenantB = Tenant::create([
            'code' => 'IDUAL_B',
            'email' => 'idual-b@example.test',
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

    /**
     * Create an inventory location and balance for the given tenant/variant.
     */
    private function createLocationAndBalance(int $tenantId, int $variantId, int $onHand = 10): InventoryBalance
    {
        $location = InventoryLocation::create([
            'tenant_id' => $tenantId,
            // `name` is not a column here; the identifier is `code`.
            'code' => 'WH-'.$tenantId.'-'.$variantId,
            // InventoryLocationType is int-backed; the string never cast.
            'type' => InventoryLocationType::WAREHOUSE->value,
            'is_active' => 1,
        ]);

        return InventoryBalance::create([
            'tenant_id' => $tenantId,
            'variant_id' => $variantId,
            'location_id' => $location->id,
            'on_hand' => $onHand,
            'reserved' => 0,
            'low_stock_threshold' => 2,
        ]);
    }


    /**
     * A product owned by a vendor in one tenant, and its variant.
     *
     * Balances are matched to a vendor through
     * product_variants -> products.vendor_id, so a bare variant id (these
     * fixtures used 1 and 9999) belongs to nobody and every vendor-scoped
     * listing came back empty.
     */
    private function createVendorVariant(int $tenantId, ?int $vendorId = null): ProductVariant
    {
        $product = Product::create([
            'tenant_id' => $tenantId,
            'vendor_id' => $vendorId ?? $this->vendor->id,
            'type' => 1,
            'status' => 1,
            'sku' => 'IDUAL-'.uniqid(),
            'name' => 'Inventory Product '.uniqid(),
        ]);

        return ProductVariant::create([
            'product_id' => $product->id,
            'tenant_id' => $tenantId,
            'sku' => 'IDUAL-V-'.uniqid(),
            'price' => '10.00',
            'is_active' => 1,
        ]);
    }

    // ─── Authentication gate ───────────────────────────────────────────────

    public function test_unauthenticated_balance_index_returns_401(): void
    {
        $this->approve($this->tenantA->id);

        $response = $this->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/inventory/balances');

        $response->assertUnauthorized();
    }

    public function test_unauthenticated_adjustment_store_returns_401(): void
    {
        $this->approve($this->tenantA->id);

        $response = $this->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->withHeader('Content-Type', 'application/json')
            ->postJson('/api/vendor/v1/inventory/adjustments', [
                'reason' => 'test',
                'items' => [],
            ]);

        $response->assertUnauthorized();
    }

    // ─── Anti-enumeration: missing / invalid X-Tenant-ID → 404 ─────────────

    public function test_missing_tenant_header_on_balance_index_returns_404_with_envelope(): void
    {
        $this->approve($this->tenantA->id);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->getJson('/api/vendor/v1/inventory/balances');

        $response->assertNotFound();
        $response->assertJsonPath('statusCode', 404);
        $response->assertJsonPath('success', false);
    }

    public function test_missing_tenant_header_on_adjustment_store_returns_404(): void
    {
        $this->approve($this->tenantA->id);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('Content-Type', 'application/json')
            ->postJson('/api/vendor/v1/inventory/adjustments', [
                'reason' => 'test',
                'items' => [],
            ]);

        $response->assertNotFound();
    }

    public function test_non_numeric_tenant_header_returns_404(): void
    {
        $this->approve($this->tenantA->id);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', 'not-a-tenant')
            ->getJson('/api/vendor/v1/inventory/balances');

        $response->assertNotFound();
    }

    // ─── Dual-scoped (vendor_id + tenant_id) balance listing ────────────────

    public function test_approved_workspace_balance_index_returns_only_that_tenant_rows(): void
    {
        $this->approve($this->tenantA->id);
        $this->approve($this->tenantB->id);

        // Seed balances for this vendor's own variants in both tenants.
        $this->createLocationAndBalance($this->tenantA->id, (int) $this->createVendorVariant($this->tenantA->id)->id, 10);
        $this->createLocationAndBalance($this->tenantB->id, (int) $this->createVendorVariant($this->tenantB->id)->id, 20);

        // Active workspace is Tenant A — only Tenant A's balance must appear.
        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/inventory/balances');

        $response->assertOk();
        $response->assertJsonPath('success', true);
        // Pagination: data.data is the balances array.
        $response->assertJsonPath('data.data.0.on_hand', 10);
        // Tenant B's balance (on_hand: 20) must NOT appear.
        $response->assertJsonMissing(['on_hand' => 20]);
    }

    public function test_switching_workspace_filters_balances_correctly(): void
    {
        $this->approve($this->tenantA->id);
        $this->approve($this->tenantB->id);

        $this->createLocationAndBalance($this->tenantA->id, (int) $this->createVendorVariant($this->tenantA->id)->id, 10);
        $this->createLocationAndBalance($this->tenantB->id, (int) $this->createVendorVariant($this->tenantB->id)->id, 20);

        // First request: Tenant A.
        $responseA = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/inventory/balances');

        $responseA->assertJsonPath('data.data.0.on_hand', 10);

        // Second request: Tenant B.
        $responseB = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantB->id)
            ->getJson('/api/vendor/v1/inventory/balances');

        $responseB->assertJsonPath('data.data.0.on_hand', 20);
    }

    // ─── Adjustment ownership validation → 404 (not 403) ────────────────────

    public function test_adjustment_store_with_unowned_variant_returns_404(): void
    {
        $this->approve($this->tenantA->id);

        // A variant that exists but belongs to a different vendor. An id that
        // exists nowhere is a 422 from the `exists:` rule, which says nothing
        // about ownership — the anti-enumeration 404 is about a real row the
        // caller may not see.
        $otherVendor = Vendor::create([
            'slug' => 'other-inventory-vendor',
            'email' => 'other-inventory@example.test',
            'phone' => '+6000000051',
            'is_active' => 1,
        ]);
        $foreign = $this->createVendorVariant($this->tenantA->id, (int) $otherVendor->id);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->withHeader('Content-Type', 'application/json')
            ->postJson('/api/vendor/v1/inventory/adjustments', [
                'reason' => 'Damage',
                'items' => [
                    ['variant_id' => (int) $foreign->id, 'quantity_change' => -5],
                ],
            ]);

        // Ownership miss returns 404 (anti-enumeration), not 403.
        $response->assertNotFound();
    }

    public function test_adjustment_store_with_cross_tenant_variant_returns_404(): void
    {
        $this->approve($this->tenantA->id);
        $this->approve($this->tenantB->id);

        // The vendor's own variant, but in Tenant B: from the Tenant A
        // workspace it is out of scope and must read as missing.
        $inTenantB = $this->createVendorVariant($this->tenantB->id);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->withHeader('Content-Type', 'application/json')
            ->postJson('/api/vendor/v1/inventory/adjustments', [
                'reason' => 'Recount',
                'items' => [
                    ['variant_id' => (int) $inTenantB->id, 'quantity_change' => 2],
                ],
            ]);

        $response->assertNotFound();
    }

    // ─── I1: stock rows carry product identity ──────────────────────────────

    public function test_balance_index_exposes_product_identity(): void
    {
        $this->approve($this->tenantA->id);

        $variant = $this->createVendorVariant($this->tenantA->id);
        $variant->fill(['name' => 'Large / Red'])->save();
        $this->createLocationAndBalance($this->tenantA->id, (int) $variant->id, 7);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/inventory/balances');

        $response->assertOk();
        $response->assertJsonPath('data.data.0.product_id', (int) $variant->product_id);
        $response->assertJsonPath('data.data.0.sku', $variant->sku);
        $response->assertJsonPath('data.data.0.variant_name', 'Large / Red');
        $response->assertJsonPath('data.data.0.product_name', $variant->product->name);
        // The pre-existing keys must still be there — additive only.
        $response->assertJsonPath('data.data.0.variant_id', (int) $variant->id);
        $response->assertJsonPath('data.data.0.on_hand', 7);
    }

    // ─── I2: filters the filter class already implemented ───────────────────

    public function test_balance_index_honours_product_id_filter(): void
    {
        $this->approve($this->tenantA->id);

        $mine = $this->createVendorVariant($this->tenantA->id);
        $other = $this->createVendorVariant($this->tenantA->id);
        $this->createLocationAndBalance($this->tenantA->id, (int) $mine->id, 11);
        $this->createLocationAndBalance($this->tenantA->id, (int) $other->id, 22);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/inventory/balances?productId='.$mine->product_id);

        $response->assertOk();
        $response->assertJsonPath('data.pagination.total', 1);
        $response->assertJsonPath('data.data.0.on_hand', 11);
        $response->assertJsonMissing(['on_hand' => 22]);
    }

    public function test_balance_index_accepts_both_per_page_spellings(): void
    {
        $this->approve($this->tenantA->id);

        foreach (range(1, 3) as $i) {
            $this->createLocationAndBalance(
                $this->tenantA->id,
                (int) $this->createVendorVariant($this->tenantA->id)->id,
                $i,
            );
        }

        $snake = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/inventory/balances?per_page=2');

        $snake->assertOk();
        $snake->assertJsonPath('data.pagination.per_page', 2);
        $snake->assertJsonCount(2, 'data.data');

        // The old camelCase spelling must keep working (non-breaking).
        $camel = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/inventory/balances?perPage=1');

        $camel->assertOk();
        $camel->assertJsonPath('data.pagination.per_page', 1);
    }

    // ─── I3: the vendor can read back the adjustments it posted ─────────────

    public function test_adjustment_index_returns_vendors_own_adjustment(): void
    {
        $this->approve($this->tenantA->id);

        $variant = $this->createVendorVariant($this->tenantA->id);
        $this->createLocationAndBalance($this->tenantA->id, (int) $variant->id, 10);

        $store = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->postJson('/api/vendor/v1/inventory/adjustments', [
                'reason' => 'Damage',
                'items' => [
                    ['variant_id' => (int) $variant->id, 'quantity_change' => -3],
                ],
            ]);

        // ApiResponseTrait::successResponse() always emits HTTP 200 for a
        // success envelope, whatever code the caller passes.
        $store->assertOk();
        $store->assertJsonPath('success', true);

        $index = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/inventory/adjustments');

        $index->assertOk();
        $index->assertJsonPath('data.pagination.total', 1);
        $index->assertJsonPath('data.data.0.reason', 'Damage');
        $index->assertJsonPath('data.data.0.items.0.variant_id', (int) $variant->id);
        $index->assertJsonPath('data.data.0.items.0.quantity_change', -3);
    }

    public function test_adjustment_index_is_tenant_scoped(): void
    {
        $this->approve($this->tenantA->id);
        $this->approve($this->tenantB->id);

        $variantA = $this->createVendorVariant($this->tenantA->id);
        $this->createLocationAndBalance($this->tenantA->id, (int) $variantA->id, 10);

        $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->postJson('/api/vendor/v1/inventory/adjustments', [
                'reason' => 'Tenant A only',
                'items' => [['variant_id' => (int) $variantA->id, 'quantity_change' => -1]],
            ])->assertOk();

        // Same vendor, other workspace: the Tenant A adjustment must not leak.
        $index = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantB->id)
            ->getJson('/api/vendor/v1/inventory/adjustments');

        $index->assertOk();
        $index->assertJsonPath('data.pagination.total', 0);
        $index->assertJsonMissing(['reason' => 'Tenant A only']);
    }

    public function test_adjustment_index_excludes_other_vendors_adjustments(): void
    {
        $this->approve($this->tenantA->id);

        $otherVendor = Vendor::create([
            'slug' => 'adjustment-other-vendor',
            'email' => 'adjustment-other@example.test',
            'phone' => '+6000000052',
            'is_active' => 1,
        ]);
        $foreign = $this->createVendorVariant($this->tenantA->id, (int) $otherVendor->id);
        $balance = $this->createLocationAndBalance($this->tenantA->id, (int) $foreign->id, 10);

        $adjustment = InventoryAdjustment::create([
            'tenant_id' => $this->tenantA->id,
            'location_id' => $balance->location_id,
            'reason' => 'Someone else stock',
        ]);
        InventoryAdjustmentItem::create([
            'adjustment_id' => $adjustment->id,
            'variant_id' => $foreign->id,
            'quantity_change' => -4,
        ]);

        $index = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/inventory/adjustments');

        $index->assertOk();
        $index->assertJsonPath('data.pagination.total', 0);
        $index->assertJsonMissing(['reason' => 'Someone else stock']);
    }

    public function test_adjustment_index_redacts_other_vendors_lines_from_a_shared_adjustment(): void
    {
        $this->approve($this->tenantA->id);

        $otherVendor = Vendor::create([
            'slug' => 'shared-adjustment-vendor',
            'email' => 'shared-adjustment@example.test',
            'phone' => '+6000000053',
            'is_active' => 1,
        ]);

        $mine = $this->createVendorVariant($this->tenantA->id);
        $theirs = $this->createVendorVariant($this->tenantA->id, (int) $otherVendor->id);
        $balance = $this->createLocationAndBalance($this->tenantA->id, (int) $mine->id, 10);

        // A tenant-authored recount spanning two vendors.
        $adjustment = InventoryAdjustment::create([
            'tenant_id' => $this->tenantA->id,
            'location_id' => $balance->location_id,
            'reason' => 'Warehouse recount',
        ]);
        InventoryAdjustmentItem::create([
            'adjustment_id' => $adjustment->id,
            'variant_id' => $mine->id,
            'quantity_change' => -1,
        ]);
        InventoryAdjustmentItem::create([
            'adjustment_id' => $adjustment->id,
            'variant_id' => $theirs->id,
            'quantity_change' => -9,
        ]);

        $index = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/inventory/adjustments');

        $index->assertOk();
        $index->assertJsonPath('data.pagination.total', 1);
        $index->assertJsonCount(1, 'data.data.0.items');
        $index->assertJsonPath('data.data.0.items.0.variant_id', (int) $mine->id);
        // The other vendor's quantity must never appear.
        $index->assertJsonMissing(['quantity_change' => -9]);
    }

    public function test_unauthenticated_adjustment_index_returns_401(): void
    {
        $this->approve($this->tenantA->id);

        $response = $this->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/inventory/adjustments');

        $response->assertUnauthorized();
    }

    public function test_missing_tenant_header_on_adjustment_index_returns_404(): void
    {
        $this->approve($this->tenantA->id);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->getJson('/api/vendor/v1/inventory/adjustments');

        $response->assertNotFound();
    }

    public function test_unapproved_tenant_vendor_status_returns_404(): void
    {
        // Create the tenant_vendors row but set status to PENDING (not APPROVED).
        TenantVendor::create([
            'tenant_id' => $this->tenantA->id,
            'vendor_id' => $this->vendor->id,
            'status' => TenantVendorStatus::PENDING->value,
        ]);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/inventory/balances');

        // Middleware enforcement: unapproved tenant_vendors → 404.
        $response->assertNotFound();
    }
}
