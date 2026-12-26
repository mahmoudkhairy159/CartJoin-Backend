<?php

declare(strict_types=1);

namespace Modules\Product\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
 * REQ-035-001 (CRITICAL, NON-NEGOTIABLE) — Vendor Product surface dual-scoping
 * via the shared ResolveVendorTenantMiddleware (from 030-vendor-audit).
 *
 * Before this audit, the Vendor ProductController resolved tenant scope from
 * VendorAdmin.tenant_id — an attribute that does not exist — so every vendor
 * product request returned empty/404. The bug existed in three places:
 * the controller, ProductService::resolvedTenantId(), and both Vendor
 * FormRequests. Now the shared middleware validates X-Tenant-ID + approved
 * tenant_vendors row and merges the resolved tenant_id into the request.
 *
 * This test pins the enforced contract:
 *   1. Approved workspace → 200 with products for that tenant.
 *   2. Missing X-Tenant-ID → 404.
 *   3. Non-numeric X-Tenant-ID → 404.
 *   4. Pending/suspended/rejected relationship → 404.
 *   5. No relationship at all → 404.
 *   6. Cross-workspace product invisible.
 *   7. 404 bodies identical (anti-enumeration).
 *   8. Vendor store() persists correct tenant_id under approved workspace.
 */
class ProductVendorDualScopingTest extends TestCase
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
            'slug' => 'prod-dual-vendor',
            'email' => 'prod-dual@example.test',
            'phone' => '+6000000010',
            'is_active' => 1,
        ]);

        $role = VendorRole::create([
            'vendor_id' => $this->vendor->id,
            'permission_type' => VendorRole::PERMISSION_TYPE_ALL,
        ]);

        $this->vendorAdmin = VendorAdmin::create([
            'vendor_id' => $this->vendor->id,
            'role_id' => $role->id,
            'name' => 'Product Dual Scope Admin',
            'email' => 'prod-dual-admin@example.test',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'blocked' => 0,
        ]);

        $this->tenantA = Tenant::create([
            'code' => 'PDUAL_A',
            'email' => 'pdual-a@example.test',
            'phone' => '+6100000010',
            'is_active' => 1,
        ]);

        $this->tenantB = Tenant::create([
            'code' => 'PDUAL_B',
            'email' => 'pdual-b@example.test',
            'phone' => '+6100000011',
            'is_active' => 1,
        ]);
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

    private function createProduct(int $tenantId, string $name, ?int $vendorId = null): Product
    {
        $product = Product::create([
            'tenant_id' => $tenantId,
            'vendor_id' => $vendorId ?? $this->vendor->id,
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

    // ─── Dual-Scoping Contract ──────────────────────────────────────────────

    public function test_approved_workspace_returns_products_for_that_tenant(): void
    {
        $this->approve($this->tenantA->id);
        $product = $this->createProduct($this->tenantA->id, 'Nike Shoe');

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/product/products');

        $response->assertOk();
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('data.data.0.id', $product->id);
    }

    public function test_approved_workspace_show_returns_product(): void
    {
        $this->approve($this->tenantA->id);
        $product = $this->createProduct($this->tenantA->id, 'Adidas Shirt');
        $product->translateOrNew('ar')->fill(['name' => 'قميص أديداس', 'slug' => 'adidas-shirt-ar']);
        $product->save();

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/product/products/'.$product->id);

        $response->assertOk();
        $response->assertJsonPath('data.id', $product->id);
        $response->assertJsonPath('data.name', 'Adidas Shirt');

        $this->getJson('/api/vendor/v1/product/products/'.$product->id, ['Accept-Language' => 'ar-SA'])
            ->assertOk()
            ->assertJsonPath('data.name', 'قميص أديداس');
    }

    public function test_missing_tenant_header_returns_404(): void
    {
        $this->approve($this->tenantA->id);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->getJson('/api/vendor/v1/product/products');

        $response->assertNotFound();
        $response->assertJsonPath('statusCode', 404);
    }

    public function test_non_numeric_tenant_header_returns_404(): void
    {
        $this->approve($this->tenantA->id);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', 'not-a-tenant')
            ->getJson('/api/vendor/v1/product/products');

        $response->assertNotFound();
    }

    public function test_pending_relationship_returns_404(): void
    {
        $this->relate($this->tenantA->id, TenantVendorStatus::PENDING);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/product/products');

        $response->assertNotFound();
    }

    public function test_suspended_relationship_returns_404(): void
    {
        $this->relate($this->tenantA->id, TenantVendorStatus::SUSPENDED);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/product/products');

        $response->assertNotFound();
    }

    public function test_rejected_relationship_returns_404(): void
    {
        $this->relate($this->tenantA->id, TenantVendorStatus::REJECTED);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/product/products');

        $response->assertNotFound();
    }

    public function test_no_relationship_returns_404(): void
    {
        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/product/products');

        $response->assertNotFound();
    }

    public function test_scoped_vendor_cannot_read_or_write_a_different_vendors_product_in_the_same_store(): void
    {
        $this->approve($this->tenantA->id);
        $other = Vendor::create([
            'slug' => 'sibling-vendor',
            'email' => 'sibling-vendor@example.test',
            'phone' => '+6000000017',
            'is_active' => 1,
        ]);
        $foreign = $this->createProduct($this->tenantA->id, 'Foreign Product', $other->id);
        $path = '/api/vendor/v1/product/products/'.$foreign->id;
        $this->actingAs($this->vendorAdmin, 'vendor-api')->withHeader('X-Tenant-ID', (string) $this->tenantA->id);
        $this->getJson($path)->assertNotFound();
        $this->putJson($path, ['sort_order' => 0])->assertNotFound();
        $this->putJson($path, ['sort_order' => 11])->assertNotFound();
        $this->deleteJson($path)->assertNotFound();
        $this->assertDatabaseHas('products', ['id' => $foreign->id, 'vendor_id' => $other->id]);
    }

    public function test_cross_workspace_product_is_invisible(): void
    {
        $this->approve($this->tenantA->id);
        $this->approve($this->tenantB->id);

        $productB = $this->createProduct($this->tenantB->id, 'Tenant B Product');

        // Active workspace is Tenant A — product from Tenant B must not appear.
        $list = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/product/products');

        $list->assertOk();
        $list->assertJsonMissing(['id' => $productB->id]);

        // show() for a Tenant B product must 404 when workspace is Tenant A.
        $show = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/product/products/'.$productB->id);

        $show->assertNotFound();
    }

    public function test_404_body_is_identical_for_missing_and_non_approved(): void
    {
        $missing = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/product/products');

        $this->relate($this->tenantA->id, TenantVendorStatus::PENDING);
        $pending = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/product/products');

        $this->assertSame(404, $missing->getStatusCode());
        $this->assertSame(404, $pending->getStatusCode());
        $this->assertSame($missing->json(), $pending->json());
    }

    public function test_unauthenticated_request_is_rejected(): void
    {
        $this->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/product/products')
            ->assertUnauthorized();
    }

    public function test_vendor_store_persists_correct_tenant_id(): void
    {
        $this->approve($this->tenantA->id);

        $response = $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->postJson('/api/vendor/v1/product/products', [
                'en' => [
                    'name' => 'New Vendor Product',
                    'slug' => 'new-vendor-product',
                ],
                // Every supported locale's name is required by
                // StoreProductRequest, not only the default locale's.
                'ar' => [
                    'name' => 'منتج بائع جديد',
                    'slug' => 'new-vendor-product-ar',
                ],
                'type' => ProductType::SIMPLE->value,
                'sku' => 'VENDOR-SKU-001',
            ]);

        $response->assertCreated();

        // handleStore() answers 201 with a message only — there is no `data`
        // envelope, so both scopes are asserted against the persisted row.
        $this->assertDatabaseHas('products', [
            'sku' => 'VENDOR-SKU-001',
            'tenant_id' => $this->tenantA->id,
            'vendor_id' => $this->vendor->id,
        ]);
    }

    public function test_vendor_product_generates_missing_slugs_and_keeps_them_on_rename(): void
    {
        $this->approve($this->tenantA->id);
        $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id);

        $payload = [
            'en' => ['name' => 'Vendor Trail Bag'],
            'ar' => ['name' => 'حقيبة رحلات'],
            'type' => ProductType::SIMPLE->value,
            'sku' => 'VENDOR-BAG',
        ];
        $this->postJson('/api/vendor/v1/product/products', $payload)->assertCreated();

        $product = Product::where('sku', 'VENDOR-BAG')->firstOrFail();
        $this->assertSame('vendor-trail-bag', $product->slug);
        $arabicSlug = $product->translate('ar')->slug;
        $this->assertNotEmpty($arabicSlug);

        $payload['en']['name'] = 'Renamed Trail Bag';
        $payload['width'] = '25.50';
        $payload['dimension_unit'] = 'cm';
        $payload['sort_order'] = 4;
        $this->putJson('/api/vendor/v1/product/products/'.$product->id, $payload)->assertOk();

        $product->refresh();
        $this->assertSame('vendor-trail-bag', $product->slug);
        $this->assertSame('vendor-trail-bag', $product->translate('en')->slug);
        $this->assertSame($arabicSlug, $product->translate('ar')->slug);
        $this->assertEquals(25.5, $product->width);
        $this->assertSame('cm', $product->dimension_unit);
        $this->assertSame(4, $product->sort_order);

        $this->postJson('/api/vendor/v1/product/products', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('sku');
    }

    public function test_store_mode_rejects_direct_vendor_offer_creation_even_with_an_old_approved_link(): void
    {
        $this->approve($this->tenantA->id);
        DB::table('tenant_settings')->where('tenant_id', $this->tenantA->id)->update(['vendor_marketplace_enabled' => 0]);
        $this->actingAs($this->vendorAdmin, 'vendor-api')->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->postJson('/api/vendor/v1/product/products', ['en' => ['name' => 'Blocked external draft'], 'ar' => ['name' => 'مسودة خارجية مرفوضة'], 'type' => 1, 'sku' => 'BLOCKED-STORE-OFFER'])
            ->assertUnprocessable()->assertJsonValidationErrors('vendor_id');
        self::assertDatabaseMissing('products', ['sku' => 'BLOCKED-STORE-OFFER']);
    }
}
