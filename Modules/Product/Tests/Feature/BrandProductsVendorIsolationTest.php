<?php

declare(strict_types=1);

namespace Modules\Product\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Modules\Brand\App\Models\Brand;
use Modules\Brand\App\Models\BrandTranslation;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Enums\ProductType;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductTranslation;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorRole;
use Tests\TestCase;

/**
 * Brand Products tab isolation on the vendor surface.
 *
 * The vendor brand detail page lists a brand's products through
 * GET /api/vendor/v1/product/products?brandId=<id> — the same endpoint the
 * vendor products list page uses (no dedicated nested endpoint exists or is
 * needed). These tests pin the acceptance contract for that tab:
 *
 *   1. The brand filter returns only that brand's products, narrowed to the
 *      authenticated vendor AND the current tenant workspace.
 *   2. A brand id belonging to ANOTHER tenant yields zero products — a vendor
 *      can never retrieve another tenant's brand products.
 *   3. Search cannot rescue cross-tenant rows.
 *   4. Same-tenant products of a DIFFERENT vendor stay invisible.
 *   5. A cross-tenant row that shares the brand id stays invisible (the
 *      tenant predicate protects independently of the brand filter).
 *
 * Enforcement lives server-side in ProductController::indexFilters(): the
 * client-supplied whitelist (search/status/type/brandId/categoryId) is merged
 * OVER forced tenantId (TenantContext via ResolveVendorTenantMiddleware +
 * approved tenant_vendors row) and vendorId (authenticated vendor admin);
 * ProductFilter::brandId()/tenantId()/vendorId() plus the repository tenant
 * predicate apply them. A wrong-tenant request cannot 403/leak — it simply
 * has no rows (and the middleware itself 404s non-approved workspaces).
 */
class BrandProductsVendorIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Vendor $vendor;

    private VendorAdmin $vendorAdmin;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private Brand $brandA;

    private Brand $brandB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->vendor = Vendor::create([
            'slug' => 'brand-prod-vendor',
            'email' => 'brand-prod@example.test',
            'phone' => '+6000000020',
            'is_active' => 1,
        ]);

        $role = VendorRole::create([
            'vendor_id' => $this->vendor->id,
            'permission_type' => VendorRole::PERMISSION_TYPE_ALL,
        ]);

        $this->vendorAdmin = VendorAdmin::create([
            'vendor_id' => $this->vendor->id,
            'role_id' => $role->id,
            'name' => 'Brand Products Isolation Admin',
            'email' => 'brand-prod-admin@example.test',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'blocked' => 0,
        ]);

        $this->tenantA = Tenant::create([
            'code' => 'BPROD_A',
            'email' => 'bprod-a@example.test',
            'phone' => '+6100000020',
            'is_active' => 1,
        ]);

        $this->tenantB = Tenant::create([
            'code' => 'BPROD_B',
            'email' => 'bprod-b@example.test',
            'phone' => '+6100000021',
            'is_active' => 1,
        ]);

        $this->approve($this->tenantA->id);

        $this->brandA = $this->createBrand($this->tenantA->id, 'Isolation Brand A');
        $this->brandB = $this->createBrand($this->tenantB->id, 'Isolation Brand B');
    }

    private function approve(int $tenantId): void
    {
        TenantVendor::create([
            'tenant_id' => $tenantId,
            'vendor_id' => $this->vendor->id,
            'status' => TenantVendorStatus::APPROVED->value,
        ]);
    }

    private function createBrand(int $tenantId, string $name): Brand
    {
        $brand = Brand::create([
            'tenant_id' => $tenantId,
            'is_active' => 1,
        ]);

        BrandTranslation::create([
            'brand_id' => $brand->id,
            'locale' => 'en',
            'name' => $name,
            'slug' => \Str::slug($name).'-'.$brand->id,
            'description' => "{$name} description",
        ]);

        return $brand;
    }

    private function createProduct(int $tenantId, string $name, ?int $brandId = null, ?int $vendorId = null): Product
    {
        $product = Product::create([
            'tenant_id' => $tenantId,
            'vendor_id' => $vendorId ?? $this->vendor->id,
            'brand_id' => $brandId,
            'type' => ProductType::SIMPLE->value,
            'status' => ProductStatus::ACTIVE->value,
            'sku' => 'SKU-'.strtoupper(\Str::slug($name)).'-'.rand(100, 999),
        ]);

        ProductTranslation::create([
            'product_id' => $product->id,
            'locale' => 'en',
            'name' => $name,
            'slug' => \Str::slug($name).'-'.$product->id,
            'description' => "{$name} description",
        ]);

        return $product;
    }

    /**
     * The request the vendor dashboard's brand Products tab sends
     * (X-Tenant-ID pins the workspace; brandId pins the brand).
     */
    private function listProducts(array $query = []): TestResponse
    {
        return $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/product/products?'.http_build_query($query));
    }

    // ─── Happy path: the tab's own contract ────────────────────────────────

    public function test_brand_filter_returns_only_that_brands_products(): void
    {
        $otherBrand = $this->createBrand($this->tenantA->id, 'Isolation Brand A2');

        $first = $this->createProduct($this->tenantA->id, 'Brand A Fan', $this->brandA->id);
        $second = $this->createProduct($this->tenantA->id, 'Brand A Heater', $this->brandA->id);
        $this->createProduct($this->tenantA->id, 'Other Brand Product', $otherBrand->id);

        $response = $this->listProducts(['brandId' => $this->brandA->id]);

        $response->assertOk();
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('data.pagination.total', 2);

        $ids = collect($response->json('data.data'))->pluck('id')->sort()->values()->all();

        $this->assertSame([$first->id, $second->id], $ids);
    }

    public function test_search_narrows_within_the_brand(): void
    {
        $fan = $this->createProduct($this->tenantA->id, 'Tower Fan', $this->brandA->id);
        $this->createProduct($this->tenantA->id, 'Vacuum Cleaner', $this->brandA->id);

        $response = $this->listProducts(['brandId' => $this->brandA->id, 'search' => 'Tower Fan']);

        $response->assertOk();
        $response->assertJsonPath('data.pagination.total', 1);
        $response->assertJsonPath('data.data.0.id', $fan->id);
    }

    // ─── Isolation: cross-tenant brand products are unreachable ────────────

    public function test_cross_tenant_brand_id_returns_no_products(): void
    {
        // The other tenant's brand has products on its own workspace...
        $foreign = $this->createProduct($this->tenantB->id, 'Foreign Brand Product', $this->brandB->id);
        $this->assertNotNull($foreign->id);

        // ...but this vendor's token cannot reach them through the brand id.
        $response = $this->listProducts(['brandId' => $this->brandB->id]);

        $response->assertOk();
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('data.data', []);
        $response->assertJsonPath('data.pagination.total', 0);
    }

    public function test_cross_tenant_brand_id_with_search_still_returns_no_products(): void
    {
        $this->createProduct($this->tenantB->id, 'Foreign Brand Product', $this->brandB->id);

        $response = $this->listProducts([
            'brandId' => $this->brandB->id,
            'search' => 'Foreign Brand Product',
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.data', []);
    }

    public function test_same_tenant_other_vendors_products_are_invisible(): void
    {
        $foreignVendor = Vendor::create([
            'slug' => 'brand-prod-foreign-vendor',
            'email' => 'brand-prod-foreign@example.test',
            'phone' => '+6000000021',
            'is_active' => 1,
        ]);

        $mine = $this->createProduct($this->tenantA->id, 'My Brand Product', $this->brandA->id);
        $this->createProduct($this->tenantA->id, 'Foreign Vendor Product', $this->brandA->id, $foreignVendor->id);

        $response = $this->listProducts(['brandId' => $this->brandA->id]);

        $response->assertOk();
        $response->assertJsonPath('data.pagination.total', 1);
        $response->assertJsonPath('data.data.0.id', $mine->id);
    }

    public function test_cross_tenant_product_sharing_brand_id_is_invisible(): void
    {
        // A row in tenant B that references THIS tenant's brand id — the tenant
        // predicate must exclude it even though the brand filter matches.
        $this->createProduct($this->tenantB->id, 'Cross Tenant Row', $this->brandA->id);

        $mine = $this->createProduct($this->tenantA->id, 'My Isolated Product', $this->brandA->id);

        $response = $this->listProducts(['brandId' => $this->brandA->id]);

        $response->assertOk();
        $response->assertJsonPath('data.pagination.total', 1);
        $response->assertJsonPath('data.data.0.id', $mine->id);
    }
}
