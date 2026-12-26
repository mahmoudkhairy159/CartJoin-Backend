<?php

declare(strict_types=1);

namespace Modules\FlashSale\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\FlashSale\App\Enums\FlashSaleStatus;
use Modules\FlashSale\App\Models\FlashSale;
use Modules\FlashSale\App\Models\FlashSaleProduct;
use Modules\FlashSale\App\Models\FlashSaleTranslation;
use Modules\Inventory\App\Enums\InventoryLocationType;
use Modules\Inventory\App\Models\InventoryBalance;
use Modules\Inventory\App\Models\InventoryLocation;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Settings\App\Models\FeatureRelease;
use Modules\Settings\App\Repositories\FeatureReleaseRepository;
use Modules\Settings\App\Support\FlashSaleRelease;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

/**
 * §5.1 — Storefront tenant scoping (Principle I fix).
 *
 * GET /api/user/v1/flash-sales/active must:
 * - Return 404 when no tenant resolves (no header, no auth)
 * - Return only that tenant's active sales with valid X-Tenant-ID
 * - Return 404 with non-existent/non-numeric header
 * - Ignore tenant_id query parameter as a tenant source
 */
class FlashSaleStorefrontTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantA = Tenant::create([
            'code' => 'FSTORE_A',
            'email' => 'fstore-a@example.test',
            'phone' => '+8000000401',
            'is_active' => 1,
        ]);

        $this->tenantB = Tenant::create([
            'code' => 'FSTORE_B',
            'email' => 'fstore-b@example.test',
            'phone' => '+8000000402',
            'is_active' => 1,
        ]);
    }

    private function createActiveFlashSale(int $tenantId): FlashSale
    {
        $sale = FlashSale::create([
            'tenant_id' => $tenantId,
            'status' => FlashSaleStatus::ACTIVE->value,
            'starts_at' => now()->subHour()->toDateTimeString(),
            'ends_at' => now()->addHour()->toDateTimeString(),
            'published_at' => now()->subDay(),
        ]);

        FlashSaleTranslation::create([
            'flash_sale_id' => $sale->id,
            'locale' => 'en',
            'name' => 'Active Sale '.$sale->id,
            'slug' => 'active-sale-'.$sale->id,
            'description' => 'Active',
        ]);

        return $sale;
    }

    // ─── No tenant source → 404 ────────────────────────────────────────

    public function test_storefront_ignores_untrusted_store_ids_before_validating_sale_pages(): void
    {
        $sale = $this->createActiveFlashSale($this->tenantA->id);
        $root = '/api/user/v1/flash-sales/';
        $store = ['X-Tenant-ID' => (string) $this->tenantA->id];
        $this->getJson($root.'active?tenant_id='.$this->tenantA->id.'&page[]=1')->assertNotFound();
        $this->getJson($root.$sale->id.'?products_page[]=1', ['X-Tenant-ID' => (string) $this->tenantB->id])
            ->assertNotFound()->assertHeader('Cache-Control', 'no-store, private');
        foreach (['active', 'upcoming'] as $list) {
            $this->getJson($root.$list.'?currency_id[]=1&per_page[]=2&page=0', $store)
                ->assertUnprocessable()->assertJsonPath('success', false)
                ->assertJsonValidationErrors(['currency_id', 'per_page', 'page']);
        }
        $this->getJson($root.$sale->id.'?products_page[]=1&products_per_page=0', $store)
            ->assertUnprocessable()->assertJsonValidationErrors(['products_page', 'products_per_page']);
        $this->getJson($root.$sale->id.'?products_page=1&products_per_page=51', $store)
            ->assertOk()->assertJsonPath('data.id', $sale->id)
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_no_header_no_auth_returns_404(): void
    {
        $this->createActiveFlashSale($this->tenantA->id);

        $this->getJson('/api/user/v1/flash-sales/active')
            ->assertStatus(404);
    }

    public function test_tenant_id_query_param_is_ignored(): void
    {
        $this->createActiveFlashSale($this->tenantA->id);

        // tenant_id as query param is NOT a valid tenant source.
        $this->getJson('/api/user/v1/flash-sales/active?tenant_id='.$this->tenantA->id)
            ->assertStatus(404);
    }

    // ─── Valid X-Tenant-ID → scoped results ────────────────────────────

    public function test_guest_flash_sale_reads_resolve_the_same_store_when_package_tenancy_is_off(): void
    {
        config(['tenancy.enabled' => false]);
        $sale = $this->createActiveFlashSale($this->tenantA->id);
        $headers = ['X-Tenant-ID' => (string) $this->tenantB->id];

        $this->getJson('/api/user/v1/flash-sales/active', $headers)->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')->assertJsonMissing(['id' => $sale->id]);
        $this->getJson('/api/user/v1/flash-sales/'.$sale->id, $headers)->assertNotFound()
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson('/api/user/v1/flash-sales/'.$sale->id, [
            'X-Tenant-ID' => (string) $this->tenantA->id,
        ])->assertOk()->assertJsonPath('data.id', $sale->id);
    }

    public function test_valid_header_returns_own_tenant_sales(): void
    {
        $saleA = $this->createActiveFlashSale($this->tenantA->id);
        $this->createActiveFlashSale($this->tenantB->id);

        $response = $this->getJson(
            '/api/user/v1/flash-sales/active',
            ['X-Tenant-ID' => (string) $this->tenantA->id]
        );

        $response->assertOk();

        $ids = collect($response->json('data.data'))->pluck('id');
        $this->assertTrue($ids->contains($saleA->id));
        $this->assertFalse($ids->contains(
            FlashSale::where('tenant_id', $this->tenantB->id)->first()->id
        ));
    }

    public function test_release_off_hides_listing_and_detail_while_a_named_pilot_can_see_them(): void
    {
        $sale = $this->createActiveFlashSale((int) $this->tenantA->id);
        $other = $this->createActiveFlashSale((int) $this->tenantB->id);
        $release = FeatureRelease::query()->where('key', FlashSaleRelease::KEY)->sole();
        $repository = app(FeatureReleaseRepository::class);
        $repository->savePolicy($release, $repository->audience($release), [
            'enabled' => true, 'percentage' => 0, 'tenant_ids' => [(int) $this->tenantA->id],
            'excluded_tenant_ids' => [], 'owner' => 'Flash sale pilot', 'expires_at' => now()->addDay(),
            'managed' => true, 'completed' => false,
        ]);

        $this->getJson('/api/user/v1/flash-sales/active', ['X-Tenant-ID' => $this->tenantA->id])
            ->assertOk()->assertJsonPath('data.data.0.id', $sale->id);
        $this->getJson('/api/user/v1/flash-sales/'.$other->id, ['X-Tenant-ID' => $this->tenantB->id])->assertNotFound();

        $release->update(['enabled' => false]);
        $this->getJson('/api/user/v1/flash-sales/active', ['X-Tenant-ID' => $this->tenantA->id])
            ->assertOk()->assertJsonPath('data.data', []);
        $this->getJson('/api/user/v1/flash-sales/'.$sale->id, ['X-Tenant-ID' => $this->tenantA->id])->assertNotFound();
    }

    public function test_published_window_resolves_before_scheduler_and_hides_exactly_at_end(): void
    {
        $this->freezeTime();
        $sale = $this->createActiveFlashSale($this->tenantA->id);
        $sale->update(['status' => FlashSaleStatus::DRAFT, 'starts_at' => now()->addHour(), 'ends_at' => now()->addHours(2)]);
        $headers = ['X-Tenant-ID' => (string) $this->tenantA->id];

        $this->getJson('/api/user/v1/flash-sales/upcoming', $headers)
            ->assertOk()->assertJsonPath('data.data.0.phase', 'scheduled');
        $this->travelTo($sale->starts_at);
        $this->getJson('/api/user/v1/flash-sales/active', $headers)
            ->assertOk()->assertJsonPath('data.data.0.phase', 'active');
        $this->getJson('/api/user/v1/flash-sales/'.$sale->id, $headers)
            ->assertOk()->assertJsonPath('data.id', $sale->id);
        $this->getJson('/api/user/v1/flash-sales/'.$sale->id, ['X-Tenant-ID' => (string) $this->tenantB->id])
            ->assertNotFound();
        $this->travelTo($sale->ends_at);
        $this->getJson('/api/user/v1/flash-sales/'.$sale->slug, $headers)->assertNotFound();
    }

    public function test_public_capped_offer_is_discoverable_without_auth_and_stops_when_exhausted(): void
    {
        $tenantId = (int) $this->tenantA->id;
        $product = Product::factory()->create([
            'tenant_id' => $tenantId, 'status' => ProductStatus::ACTIVE, 'published_at' => now()->subHour(),
        ]);
        $variant = ProductVariant::create([
            'tenant_id' => $tenantId, 'product_id' => $product->id, 'sku' => 'FLASH-AVAILABLE', 'price' => '100.00', 'is_active' => 1,
        ]);
        $location = InventoryLocation::create([
            'tenant_id' => $tenantId, 'code' => 'FLASH-LOCATION', 'type' => InventoryLocationType::WAREHOUSE, 'is_active' => 1,
        ]);
        InventoryBalance::create([
            'tenant_id' => $tenantId, 'variant_id' => $variant->id, 'location_id' => $location->id, 'on_hand' => 5, 'reserved' => 0,
        ]);

        $sale = $this->createActiveFlashSale($tenantId);
        $enrollment = FlashSaleProduct::create([
            'flash_sale_id' => $sale->id, 'tenant_id' => $tenantId, 'variant_id' => $variant->id,
            'sale_price' => '50.00', 'stock_limit' => 2, 'per_buyer_limit' => 1,
        ]);
        $headers = ['X-Tenant-ID' => (string) $tenantId];
        $path = '/api/user/v1/flash-sales/'.$sale->slug;
        $pdp = '/api/user/v1/storefront/products/'.$product->slug;
        $this->getJson($path, $headers)->assertOk()
            ->assertJsonPath('data.products.0.product_id', $product->id)
            ->assertJsonPath('data.products.0.sale_price', '50.00')
            ->assertJsonPath('data.products.0.availability', 'available');
        $this->getJson($pdp, $headers)->assertOk()
            ->assertJsonPath('data.product.variants.0.flash_sale.sale_price', '50.00');

        $enrollment->update(['sold_count' => 2]);
        $this->getJson($path, $headers)->assertOk()
            ->assertJsonPath('data.products.0.sale_price', null)
            ->assertJsonPath('data.products.0.remaining_stock', 0)
            ->assertJsonPath('data.products.0.availability', 'sold_out');
        $this->getJson($pdp, $headers)->assertOk()
            ->assertJsonPath('data.product.variants.0.flash_sale', null);
    }

    // ─── Invalid X-Tenant-ID → 404 ─────────────────────────────────────

    public function test_non_numeric_header_returns_404(): void
    {
        $this->getJson(
            '/api/user/v1/flash-sales/active',
            ['X-Tenant-ID' => 'abc']
        )->assertStatus(404);
    }

    public function test_nonexistent_header_returns_404(): void
    {
        $this->getJson(
            '/api/user/v1/flash-sales/active',
            ['X-Tenant-ID' => '999999']
        )->assertStatus(404);
    }

    public function test_zero_header_returns_404(): void
    {
        $this->getJson(
            '/api/user/v1/flash-sales/active',
            ['X-Tenant-ID' => '0']
        )->assertStatus(404);
    }
}
