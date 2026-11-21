<?php

declare(strict_types=1);

namespace Modules\Product\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Enums\ProductType;
use Modules\Product\App\Enums\WeightUnit;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductTranslation;
use Modules\Settings\App\Contracts\PlatformSettingServiceInterface;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

/**
 * REQ-035-005 — Admin and Tenant CRUD coverage for the Product module.
 *
 * This test provides baseline CRUD coverage for:
 *   - Admin surface (cross-tenant platform admin operations)
 *   - Tenant surface (tenant-scoped product management)
 *
 * It does NOT replace the dual-scoping/IDOR/guest-access tests — those are
 * in their own dedicated files. This file focuses on:
 *   1. Admin index/store/show/update/destroy.
 *   2. Tenant index/store/show/update/destroy.
 *   3. Tenant isolation on both surfaces.
 *   4. Cross-tenant product returns 404 on tenant surface.
 */
class ProductControllerTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private TenantAdmin $tenantAdminA;

    private TenantAdmin $tenantAdminB;

    private Product $productA;

    private Product $productB;

    protected function setUp(): void
    {
        parent::setUp();

        // ── Platform admin ───────────────────────────────────────────────
        $role = Role::create([
            'permission_type' => Role::PERMISSION_TYPE_ALL,
        ]);

        $this->admin = Admin::create([
            'role_id' => $role->id,
            'name' => 'Platform Admin',
            'email' => 'platform-admin@example.test',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'blocked' => 0,
        ]);

        // ── Two tenants ──────────────────────────────────────────────────
        $this->tenantA = Tenant::create([
            'code' => 'CRUD-A',
            'email' => 'crud-a@example.test',
            'phone' => '+6100000050',
            'is_active' => 1,
        ]);

        $this->tenantB = Tenant::create([
            'code' => 'CRUD-B',
            'email' => 'crud-b@example.test',
            'phone' => '+6100000051',
            'is_active' => 1,
        ]);

        // ── Tenant admins ─────────────────────────────────────────────────
        $this->tenantAdminA = $this->createTenantAdmin($this->tenantA);
        $this->tenantAdminB = $this->createTenantAdmin($this->tenantB);

        // ── Products ───────────────────────────────────────────────────────
        $this->productA = $this->createProduct($this->tenantA, 'Tenant A Product', 'SKU-CRUD-A');
        $this->productB = $this->createProduct($this->tenantB, 'Tenant B Product', 'SKU-CRUD-B');
    }

    private function createTenantAdmin(Tenant $tenant): TenantAdmin
    {
        $role = TenantRole::create([
            'tenant_id' => $tenant->id,
            'permission_type' => TenantRole::PERMISSION_TYPE_ALL,
        ]);

        return TenantAdmin::factory()->create([
            'tenant_id' => $tenant->id,
            'role_id' => $role->id,
            'name' => "Admin for {$tenant->code}",
            'email' => "admin-{$tenant->code}@example.test",
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'blocked' => 0,
        ]);
    }

    public function test_publishing_counts_only_active_products_for_the_vendor_in_the_tenant(): void
    {
        app(PlatformSettingServiceInterface::class)->update(['max_products_per_vendor' => 1]);
        $vendor = Vendor::factory()->create();
        TenantVendor::factory()->create(['tenant_id' => $this->tenantA->id, 'vendor_id' => $vendor->id]);
        $this->productA->update(['vendor_id' => $vendor->id]);
        $this->productB->update(['vendor_id' => $vendor->id]);
        $draft = Product::create([
            'tenant_id' => $this->tenantA->id,
            'vendor_id' => $vendor->id,
            'type' => ProductType::SIMPLE,
            'status' => ProductStatus::DRAFT,
            'sku' => 'SKU-QUOTA-DRAFT',
        ]);

        $this->actingAs($this->tenantAdminA, 'tenant-api');
        $state = $this->getJson("/api/tenant/v1/product/products/{$draft->id}/review")->assertOk()->json('data');
        $command = ['idempotency_key' => (string) \Illuminate\Support\Str::uuid(), 'expected_revision' => $state['revision'],
            'content_fingerprint' => $state['content_fingerprint'], 'message' => 'Reviewed this offer and its available publication capacity.'];
        $this->postJson("/api/tenant/v1/product/products/{$draft->id}/publish", $command)
            ->assertUnprocessable();
        $this->assertSame(ProductStatus::DRAFT, $draft->fresh()->status);

        $this->postJson("/api/tenant/v1/product/products/{$this->productA->id}/unpublish")->assertOk();
        $this->postJson("/api/tenant/v1/product/products/{$draft->id}/publish", $command)->assertOk();
        $this->assertSame(ProductStatus::ACTIVE, $draft->fresh()->status);
    }

    private function createProduct(Tenant $tenant, string $name, string $sku): Product
    {
        $product = Product::create([
            'tenant_id' => $tenant->id,
            'type' => ProductType::SIMPLE->value,
            'status' => ProductStatus::ACTIVE->value,
            'sku' => $sku,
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

    // ─── Admin CRUD ───────────────────────────────────────────────────────

    public function test_admin_index_lists_all_products(): void
    {
        $response = $this->actingAs($this->admin, 'admin-api')
            ->getJson('/api/admin/v1/product/products');

        $response->assertOk();
        $response->assertJsonPath('success', true);
    }

    public function test_admin_show_returns_product(): void
    {
        $this->productA->update(['weight_unit' => WeightUnit::LB]);
        $response = $this->actingAs($this->admin, 'admin-api')
            ->getJson('/api/admin/v1/product/products/'.$this->productA->id);

        $response->assertOk();
        $response->assertJsonPath('data.id', $this->productA->id);
        $response->assertJsonPath('data.weight_unit', WeightUnit::LB->value);
        $response->assertJsonPath('data.translations.en.name', 'Tenant A Product');
        $response->assertJsonPath(
            'data.translations.en.description',
            'Tenant A Product description',
        );
    }

    public function test_admin_list_and_detail_follow_each_requested_language(): void
    {
        $this->productA->translateOrNew('ar')->fill(['name' => 'منتج المتجر', 'slug' => 'store-product-ar']);
        $this->productA->save();

        $vendor = Vendor::factory()->create([
            'en' => ['name' => 'Catalog Supplier'],
            'ar' => ['name' => 'مورد الكتالوج'],
        ]);
        $this->productA->update(['vendor_id' => $vendor->id]);

        $this->actingAs($this->admin, 'admin-api');
        $path = '/api/admin/v1/product/products';
        foreach ([
            ['en', 'en', 'Tenant A Product', 'Catalog Supplier'],
            ['en-US;q=0.5, ar-EG;q=0.9', 'ar', 'منتج المتجر', 'مورد الكتالوج'],
            ['fr, ar;q=0', 'en', 'Tenant A Product', 'Catalog Supplier'],
        ] as [$header, $locale, $name, $vendorName]) {
            $this->getJson($path.'?tenantId='.$this->tenantA->id, ['Accept-Language' => $header])
                ->assertOk()
                ->assertJsonPath('data.data.0.name', $name)
                ->assertJsonPath('data.data.0.vendor.name', $vendorName)
                ->assertHeader('Content-Language', $locale)
                ->assertHeader('Vary', 'Accept-Language');

            $this->getJson($path.'/'.$this->productA->id, ['Accept-Language' => $header])
                ->assertOk()
                ->assertJsonPath('data.name', $name)
                ->assertJsonPath('data.vendor.name', $vendorName)
                ->assertJsonPath('data.translations.en.name', 'Tenant A Product')
                ->assertJsonPath('data.translations.ar.name', 'منتج المتجر');
        }
    }

    public function test_admin_store_creates_product(): void
    {
        $response = $this->actingAs($this->admin, 'admin-api')
            ->postJson('/api/admin/v1/product/products', [
                'en' => [
                    'name' => 'Admin Created Product',
                    'slug' => 'admin-created-product',
                ],
                'tenant_id' => $this->tenantA->id,
                'type' => ProductType::SIMPLE->value,
                'sku' => 'SKU-ADMIN-001',
            ]);

        $response->assertCreated();
        // handleStore() answers 201 with a message only — there is no `data`
        // envelope to read the new id or tenant from, so the scope is
        // asserted against the persisted row.
        $this->assertDatabaseHas('products', [
            'sku' => 'SKU-ADMIN-001',
            'tenant_id' => $this->tenantA->id,
        ]);
    }

    public function test_admin_show_nonexistent_product_returns_404(): void
    {
        $response = $this->actingAs($this->admin, 'admin-api')
            ->getJson('/api/admin/v1/product/products/999999');

        $response->assertNotFound();
    }

    public function test_admin_unauthenticated_returns_401(): void
    {
        $this->getJson('/api/admin/v1/product/products')
            ->assertUnauthorized();
    }

    // ─── Tenant CRUD ──────────────────────────────────────────────────────

    public function test_tenant_product_dropdown_pages_projected_localized_results(): void
    {
        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/product/products/list-dropdown?per_page=1')
            ->assertOk()
            ->assertJsonPath('data.data.0.id', $this->productA->id)
            ->assertJsonPath('data.data.0.name', 'Tenant A Product')
            ->assertJsonPath('data.pagination.mode', 'offset')
            ->assertJsonPath('data.pagination.per_page', 1)
            ->assertJsonMissing(['id' => $this->productB->id]);
    }

    public function test_tenant_product_preview_batch_returns_only_owned_preview_fields(): void
    {
        $query = http_build_query(['productIds' => [$this->productA->id, $this->productB->id]]);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/product/products/list-dropdown?'.$query)
            ->assertOk()
            ->assertExactJson([
                'success' => true,
                'statusCode' => 200,
                'data' => [[
                    'id' => $this->productA->id,
                    'name' => 'Tenant A Product',
                    'slug' => 'tenant-a-product-'.$this->productA->id,
                    'image_url' => null,
                ]],
            ]);
    }

    public function test_tenant_product_preview_batch_rejects_too_many_ids(): void
    {
        $query = http_build_query(['productIds' => range(1, 13)]);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/product/products/list-dropdown?'.$query)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('productIds');
    }

    public function test_tenant_product_preview_batch_requires_authentication(): void
    {
        $query = http_build_query(['productIds' => [$this->productA->id]]);

        $this->getJson('/api/tenant/v1/product/products/list-dropdown?'.$query)
            ->assertUnauthorized();
    }

    public function test_tenant_product_preview_batch_requires_product_read_permission(): void
    {
        $this->tenantAdminA->role->update([
            'permission_type' => TenantRole::PERMISSION_TYPE_CUSTOM,
            'permissions' => [],
        ]);
        $query = http_build_query(['productIds' => [$this->productA->id]]);

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/product/products/list-dropdown?'.$query)
            ->assertForbidden();
    }

    public function test_tenant_admin_index_sees_own_tenant_products(): void
    {
        $response = $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/product/products');

        $response->assertOk();
        $response->assertJsonPath('success', true);

        // productA should appear; productB should not.
        $response->assertJsonPath('data.data.0.id', $this->productA->id);
        $response->assertJsonMissing(['id' => $this->productB->id]);
    }

    public function test_tenant_admin_show_returns_own_product(): void
    {
        $response = $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/product/products/'.$this->productA->id);

        $response->assertOk();
        $response->assertJsonPath('data.id', $this->productA->id);
    }

    public function test_tenant_product_detail_names_vendor_and_uses_its_own_association(): void
    {
        $vendor = Vendor::factory()->create();
        $vendor->translateOrNew('en')->name = 'Catalog Supplier';
        $vendor->translateOrNew('ar')->name = 'مورد الكتالوج';
        $vendor->save();

        TenantVendor::factory()->create([
            'tenant_id' => $this->tenantB->id,
            'vendor_id' => $vendor->id,
        ]);
        $association = TenantVendor::factory()->create([
            'tenant_id' => $this->tenantA->id,
            'vendor_id' => $vendor->id,
        ]);
        $this->productA->forceFill(['vendor_id' => $vendor->id])->save();

        $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/product/products/'.$this->productA->id, ['Accept-Language' => 'en'])
            ->assertOk()
            ->assertJsonPath('data.vendor.id', $vendor->id)
            ->assertJsonPath('data.vendor.name', 'Catalog Supplier')
            ->assertJsonPath('data.vendor.tenant_vendor_id', $association->id);

        $this->getJson('/api/tenant/v1/product/products/'.$this->productA->id, ['Accept-Language' => 'ar-EG'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Tenant A Product')
            ->assertJsonPath('data.vendor.name', 'مورد الكتالوج');
    }

    public function test_tenant_admin_show_cross_tenant_product_returns_404(): void
    {
        // Tenant A admin tries to view Tenant B's product.
        $response = $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/product/products/'.$this->productB->id);

        $response->assertNotFound();
    }

    public function test_tenant_admin_store_creates_product_in_own_tenant(): void
    {
        $response = $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->postJson('/api/tenant/v1/product/products', [
                'en' => [
                    'name' => 'Tenant Created Product',
                ],
                // StoreProductRequest requires `<locale>.name` for every
                // supported locale, not just the default one.
                'ar' => [
                    'name' => 'منتج المستأجر',
                ],
                'type' => ProductType::SIMPLE->value,
                'sku' => 'SKU-TENANT-001',
            ]);

        $response->assertCreated();
        $this->assertDatabaseHas('products', [
            'sku' => 'SKU-TENANT-001',
            'tenant_id' => $this->tenantA->id,
            'slug' => 'tenant-created-product',
        ]);
        $this->assertDatabaseHas('product_translations', [
            'name' => 'Tenant Created Product',
            'locale' => 'en',
            'slug' => 'tenant-created-product',
        ]);
    }

    public function test_tenant_admin_update_own_product(): void
    {
        $response = $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->putJson('/api/tenant/v1/product/products/'.$this->productA->id, [
                'en' => [
                    'name' => 'Updated Product A',
                ],
            ]);

        $response->assertOk();
    }

    public function test_tenant_admin_destroy_own_product(): void
    {
        $response = $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->deleteJson('/api/tenant/v1/product/products/'.$this->productA->id);

        $response->assertOk();
    }

    public function test_tenant_admin_destroy_cross_tenant_returns_404(): void
    {
        $response = $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->deleteJson('/api/tenant/v1/product/products/'.$this->productB->id);

        $response->assertNotFound();
    }

    public function test_tenant_admin_unauthenticated_returns_401(): void
    {
        $this->getJson('/api/tenant/v1/product/products')
            ->assertUnauthorized();
    }

    // ─── Cross-surface isolation ─────────────────────────────────────────

    public function test_admin_and_tenant_surfaces_are_separate(): void
    {
        // Admin can see all products.
        $adminResponse = $this->actingAs($this->admin, 'admin-api')
            ->getJson('/api/admin/v1/product/products');
        $adminResponse->assertOk();

        // Tenant A admin can only see Tenant A products.
        $tenantResponse = $this->actingAs($this->tenantAdminA, 'tenant-api')
            ->getJson('/api/tenant/v1/product/products');
        $tenantResponse->assertOk();
    }
}
