<?php

declare(strict_types=1);

namespace Modules\Pricing\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Cart\App\Models\Cart;
use Modules\Cart\App\Models\CartItem;
use Modules\Currency\App\Models\Currency;
use Modules\Pricing\App\Enums\ProductPriceType;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\Product;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\TenantCustomer;
use Modules\User\App\Models\User;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorRole;
use Tests\TestCase;

/**
 * REQ-036-001 (CRITICAL, NON-NEGOTIABLE) — Vendor product-price surface
 * dual-scoping via the shared ResolveVendorTenantMiddleware (from
 * 030-vendor-audit).
 *
 * Before this audit the surface resolved its tenant from
 * VendorAdmin.tenant_id — an attribute that does not exist — in two
 * independent places:
 *   1. Vendor\ProductPriceController::indexFilters() → tenantId always null.
 *   2. ProductPriceService::scopeForCurrentGuard() (via the shared
 *      ResolvesTenantContext trait) → requireVendorOwnership() matched nothing,
 *      so show/update/destroy 404'd on EVERY row, and createOne() could not
 *      stamp a tenant.
 *
 * This test pins the enforced contract:
 *   1. Approved workspace → 200 with that tenant's vendor-owned prices.
 *   2. show/update/destroy on an owned row now succeed (the regression the
 *      two-site fix exists for).
 *   3. store() persists the resolved tenant_id AND the JWT vendor_id.
 *   4. Missing / non-numeric X-Tenant-ID → 404.
 *   5. Pending / suspended / rejected / absent relationship → 404.
 *   6. Cross-workspace row invisible (row in tenantB, workspace tenantA).
 *   7. 404 bodies identical (anti-enumeration).
 *
 * Fixtures are inserted with raw DB::table() calls, matching the rest of the
 * Pricing suite — foreign keys are disabled in the test env (phpunit.xml
 * DB_FOREIGN_KEYS=false), so the full product graph is not required.
 */
class ProductPriceVendorDualScopingTest extends TestCase
{
    use RefreshDatabase;

    private Vendor $vendor;

    private VendorAdmin $vendorAdmin;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private int $variantId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->vendor = Vendor::create([
            'slug' => 'pricing-dual-vendor',
            'email' => 'pricing-dual@example.test',
            'phone' => '+6200000001',
            'is_active' => 1,
        ]);

        // permission_type = all grants every vendorPermission: key so the test
        // isolates the dual-scope concern from RBAC.
        $role = VendorRole::create([
            'vendor_id' => $this->vendor->id,
            'permission_type' => VendorRole::PERMISSION_TYPE_ALL,
        ]);

        $this->vendorAdmin = VendorAdmin::create([
            'vendor_id' => $this->vendor->id,
            'role_id' => $role->id,
            'name' => 'Pricing Dual Scope Admin',
            'email' => 'pricing-dual-admin@example.test',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'blocked' => 0,
        ]);

        $this->tenantA = Tenant::create([
            'code' => 'PDUAL_A',
            'email' => 'pdual-a@example.test',
            'phone' => '+6300000001',
            'is_active' => 1,
        ]);

        $this->tenantB = Tenant::create([
            'code' => 'PDUAL_B',
            'email' => 'pdual-b@example.test',
            'phone' => '+6300000002',
            'is_active' => 1,
        ]);

        $this->variantId = $this->variant($this->tenantA, $this->vendor);
        DB::table('product_variants')->where('id', $this->variantId)->update(['price' => '50.00']);
    }

    private function variant(Tenant $tenant, ?Vendor $vendor): int
    {
        $product = Product::factory()->create(['tenant_id' => $tenant->id, 'vendor_id' => $vendor?->id]);

        return $product->variants()->sole()->id;
    }

    private function approve(int $tenantId): void
    {
        TenantVendor::create([
            'tenant_id' => $tenantId,
            'vendor_id' => $this->vendor->id,
            'status' => TenantVendorStatus::APPROVED->value,
        ]);
    }

    private function relate(int $tenantId, TenantVendorStatus $status): void
    {
        TenantVendor::create([
            'tenant_id' => $tenantId,
            'vendor_id' => $this->vendor->id,
            'status' => $status->value,
        ]);
    }

    /**
     * Insert a vendor-owned price row. Passing $vendorId = null produces a
     * tenant-owned row, which the vendor surface must never return.
     */
    private function insertPrice(int $tenantId, ?int $vendorId, int $minQuantity = 1): int
    {
        return DB::table('product_prices')->insertGetId([
            'variant_id' => $this->variantId,
            'tenant_id' => $tenantId,
            'vendor_id' => $vendorId,
            'type' => ProductPriceType::REGULAR->value,
            'price' => 19.99,
            'min_quantity' => $minQuantity,
            'start_at' => null,
            'end_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    // ─── Dual-Scoping Contract ──────────────────────────────────────────────

    public function test_approved_workspace_returns_prices_for_that_tenant(): void
    {
        $this->approve($this->tenantA->id);
        $priceId = $this->insertPrice($this->tenantA->id, $this->vendor->id);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/product-prices');

        $response->assertOk();
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('data.data.0.id', $priceId);
    }

    /**
     * The regression the two-site fix exists for: before 036, scopeForCurrentGuard()
     * resolved a null tenant, so requireVendorOwnership() matched nothing and
     * this returned 404 for a row the vendor genuinely owns.
     */
    public function test_show_returns_an_owned_row_instead_of_404(): void
    {
        $this->approve($this->tenantA->id);
        $priceId = $this->insertPrice($this->tenantA->id, $this->vendor->id);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/product-prices/'.$priceId);

        $response->assertOk();
        $response->assertJsonPath('data.id', $priceId);
    }

    public function test_update_succeeds_on_an_owned_row(): void
    {
        $this->approve($this->tenantA->id);
        $priceId = $this->insertPrice($this->tenantA->id, $this->vendor->id);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->putJson('/api/vendor/v1/product-prices/'.$priceId, ['price' => '24.50']);

        $response->assertOk();
        $this->assertDatabaseHas('product_prices', [
            'id' => $priceId,
            'price' => 24.50,
        ]);
    }

    public function test_destroy_succeeds_on_an_owned_row(): void
    {
        $this->approve($this->tenantA->id);
        $priceId = $this->insertPrice($this->tenantA->id, $this->vendor->id);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->deleteJson('/api/vendor/v1/product-prices/'.$priceId);

        $response->assertOk();
        $this->assertDatabaseMissing('product_prices', ['id' => $priceId]);
    }

    /**
     * store() stamps tenant_id from the resolved workspace and vendor_id from
     * the JWT — neither is trusted from the body (Principle I / IV).
     */
    public function test_store_stamps_resolved_tenant_and_jwt_vendor(): void
    {
        $this->approve($this->tenantA->id);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->postJson('/api/vendor/v1/product-prices', [
                'variant_id' => $this->variantId,
                'type' => ProductPriceType::REGULAR->value,
                'price' => '12.34',
                'min_quantity' => 1,
                // Body-supplied scope must be ignored entirely.
                'tenant_id' => $this->tenantB->id,
                'vendor_id' => 99999,
            ]);

        $response->assertCreated();
        $this->assertDatabaseHas('product_prices', [
            'variant_id' => $this->variantId,
            'tenant_id' => $this->tenantA->id,
            'vendor_id' => $this->vendor->id,
            'price' => 12.34,
        ]);
        $this->assertDatabaseMissing('product_prices', ['tenant_id' => $this->tenantB->id]);
    }

    public function test_vendor_price_assignment_requires_both_the_variant_and_product_in_the_active_workspace(): void
    {
        $this->approve($this->tenantA->id);
        $this->approve($this->tenantB->id);
        $foreign = $this->variant($this->tenantB, $this->vendor);
        $otherSeller = $this->variant($this->tenantA, Vendor::factory()->create());
        $tenantOwned = $this->variant($this->tenantA, null);
        $mismatched = $this->variant($this->tenantB, $this->vendor);
        DB::table('product_variants')->where('id', $mismatched)->update(['tenant_id' => $this->tenantA->id]);
        $replacement = $this->variant($this->tenantA, $this->vendor);
        $priceId = $this->insertPrice($this->tenantA->id, $this->vendor->id);
        $this->actingAs($this->vendorAdmin, 'vendor-api')->withHeader('X-Tenant-ID', (string) $this->tenantA->id);
        $url = '/api/vendor/v1/product-prices';
        $payload = ['type' => ProductPriceType::REGULAR->value, 'price' => '12.00', 'min_quantity' => 2];

        $denial = null;
        foreach ([$foreign, $otherSeller, $tenantOwned, $mismatched, $replacement + 1000] as $variantId) {
            $body = ['variant_id' => $variantId] + $payload;
            $response = $this->postJson($url, $body)->assertNotFound()->assertJsonStructure(['errors' => ['variant_id']]);
            $denial ??= $response->json();
            $response->assertExactJson($denial);
            $this->putJson($url.'/'.$priceId, $body)->assertNotFound()->assertExactJson($denial);
        }
        $this->assertDatabaseCount('product_prices', 1);
        $this->assertDatabaseHas('product_prices', ['id' => $priceId, 'variant_id' => $this->variantId, 'price' => '19.99']);
        $this->putJson($url.'/'.$priceId, ['variant_id' => $replacement])->assertOk();
        $this->assertDatabaseHas('product_prices', ['id' => $priceId, 'variant_id' => $replacement]);
    }

    public function test_vendor_prices_reject_malformed_variant_ids_before_ownership_checks(): void
    {
        $this->approve($this->tenantA->id);
        $priceId = $this->insertPrice($this->tenantA->id, $this->vendor->id);
        $this->actingAs($this->vendorAdmin, 'vendor-api')->withHeader('X-Tenant-ID', (string) $this->tenantA->id);
        $url = '/api/vendor/v1/product-prices';
        foreach ([[$this->variantId], 0, -1, 'oops', null] as $invalid) {
            $body = ['variant_id' => $invalid, 'type' => ProductPriceType::REGULAR->value, 'price' => '12.00', 'min_quantity' => 2];
            $this->postJson($url, $body)->assertUnprocessable()->assertJsonValidationErrors('variant_id');
            $this->putJson($url.'/'.$priceId, $body)->assertUnprocessable()->assertJsonValidationErrors('variant_id');
        }
        $this->assertDatabaseCount('product_prices', 1);
    }

    public function test_vendor_tiers_are_opt_in_and_use_the_same_amount_in_display_and_cart(): void
    {
        $tenantId = (int) $this->tenantA->id;
        $this->approve($tenantId);
        DB::table('tenant_settings')->where('tenant_id', $tenantId)->update(['vendor_marketplace_enabled' => 1]);
        $product = Product::factory()->create([
            'tenant_id' => $tenantId,
            'vendor_id' => $this->vendor->id,
            'status' => ProductStatus::ACTIVE,
            'published_at' => now()->subMinute(),
        ]);
        DB::table('product_variants')->where('id', $this->variantId)->update(['product_id' => $product->id]);
        $this->insertPrice($tenantId, null);

        $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $tenantId)
            ->postJson('/api/vendor/v1/product-prices', [
                'variant_id' => $this->variantId,
                'type' => ProductPriceType::REGULAR->value,
                'price' => '12.34',
                'min_quantity' => 2,
            ])->assertCreated();

        $buyer = User::factory()->create(['tenant_id' => $tenantId]);
        TenantCustomer::query()->firstOrCreate(['tenant_id' => $tenantId, 'user_id' => $buyer->id]);
        $currency = Currency::query()->firstOrCreate(['code' => config('cart.default_currency', 'USD')], [
            'symbol' => '$', 'exchange_rate' => '1.00', 'is_active' => 1,
        ]);
        $cart = Cart::create([
            'tenant_id' => $tenantId, 'user_id' => $buyer->id, 'currency_id' => $currency->id,
            'expires_at' => now()->addDay(),
        ]);
        CartItem::create([
            'cart_id' => $cart->id, 'tenant_id' => $tenantId, 'variant_id' => $this->variantId,
            'quantity' => 2, 'unit_price' => '50.00', 'line_total' => '100.00',
        ]);

        $this->actingAs($buyer, 'user-api');
        $display = '/api/user/v1/products/'.$this->variantId.'/price-quote?mode=display&quantity=';

        config(['pricing.vendor_tier_tenants' => '']);
        $this->getJson($display.'2')->assertOk()->assertJsonPath('data.payable_unit_amount', '19.99');
        $this->getJson('/api/user/v1/cart')->assertOk()->assertJsonPath('data.items.0.unit_price', '19.99');

        config(['pricing.vendor_tier_tenants' => (string) $tenantId]);
        $this->getJson($display.'2')->assertOk()->assertJsonPath('data.payable_unit_amount', '12.34');
        $this->getJson('/api/user/v1/cart')->assertOk()->assertJsonPath('data.items.0.unit_price', '12.34');
        $this->getJson($display.'1')->assertOk()->assertJsonPath('data.payable_unit_amount', '19.99');
    }

    // ─── Rejection paths (all 404, never 403) ───────────────────────────────

    public function test_missing_tenant_header_returns_404(): void
    {
        $this->approve($this->tenantA->id);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->getJson('/api/vendor/v1/product-prices');

        $response->assertNotFound();
        $response->assertJsonPath('statusCode', 404);
    }

    public function test_non_numeric_tenant_header_returns_404(): void
    {
        $this->approve($this->tenantA->id);

        $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', 'not-a-tenant')
            ->getJson('/api/vendor/v1/product-prices')
            ->assertNotFound();
    }

    public function test_pending_relationship_returns_404(): void
    {
        $this->relate($this->tenantA->id, TenantVendorStatus::PENDING);

        $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/product-prices')
            ->assertNotFound();
    }

    public function test_suspended_relationship_returns_404(): void
    {
        $this->relate($this->tenantA->id, TenantVendorStatus::SUSPENDED);

        $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/product-prices')
            ->assertNotFound();
    }

    public function test_rejected_relationship_returns_404(): void
    {
        $this->relate($this->tenantA->id, TenantVendorStatus::REJECTED);

        $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/product-prices')
            ->assertNotFound();
    }

    public function test_no_relationship_returns_404(): void
    {
        $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/product-prices')
            ->assertNotFound();
    }

    // ─── Isolation ──────────────────────────────────────────────────────────

    public function test_cross_workspace_price_row_is_invisible(): void
    {
        $this->approve($this->tenantA->id);
        $this->approve($this->tenantB->id);

        $priceB = $this->insertPrice($this->tenantB->id, $this->vendor->id);

        // Active workspace is Tenant A — Tenant B's row must not appear.
        $list = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/product-prices');

        $list->assertOk();
        $list->assertJsonMissing(['id' => $priceB]);

        // show() for Tenant B's row must 404 when the workspace is Tenant A.
        $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/product-prices/'.$priceB)
            ->assertNotFound();
    }

    /**
     * A tenant-owned row (vendor_id IS NULL) belongs to the tenant admin, not
     * the vendor — it must stay invisible on the vendor surface even inside the
     * correct workspace.
     */
    public function test_tenant_owned_row_is_invisible_to_the_vendor(): void
    {
        $this->approve($this->tenantA->id);
        $tenantOwned = $this->insertPrice($this->tenantA->id, null);

        $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/product-prices/'.$tenantOwned)
            ->assertNotFound();
    }

    /**
     * Anti-enumeration regression guard — the 404 body for "no relationship"
     * and "pending relationship" must be identical so a caller cannot probe
     * which applies.
     */
    public function test_404_body_is_identical_for_missing_and_non_approved(): void
    {
        $missing = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/product-prices');

        $this->relate($this->tenantA->id, TenantVendorStatus::PENDING);
        $pending = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/product-prices');

        $this->assertSame(404, $missing->getStatusCode());
        $this->assertSame(404, $pending->getStatusCode());
        $this->assertSame($missing->json(), $pending->json());
    }

    public function test_unauthenticated_request_is_rejected(): void
    {
        $this->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/product-prices')
            ->assertUnauthorized();
    }
}
