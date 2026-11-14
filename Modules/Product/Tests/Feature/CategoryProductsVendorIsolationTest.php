<?php

declare(strict_types=1);

namespace Modules\Product\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Modules\Category\App\Models\Category;
use Modules\Category\App\Models\CategoryTranslation;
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
 * Category Products tab isolation on the vendor surface.
 *
 * The vendor category detail page lists a category's products through
 * GET /api/vendor/v1/product/products?categoryId=<id> — the same endpoint the
 * vendor products list page uses (no dedicated nested endpoint exists or is
 * needed). These tests pin the acceptance contract for that tab:
 *
 *   1. The category filter returns only products attached to that category
 *      (pivot `product_category`), narrowed to the authenticated vendor AND
 *      the current tenant workspace.
 *   2. A category id belonging to ANOTHER tenant yields zero products — a
 *      vendor can never retrieve another tenant's category products.
 *   3. Search cannot rescue cross-tenant rows.
 *   4. Same-tenant products of a DIFFERENT vendor stay invisible.
 *   5. A cross-tenant row attached to the same category id stays invisible
 *      (the tenant predicate protects independently of the category filter).
 *
 * Enforcement lives server-side in ProductController::indexFilters(): the
 * client-supplied whitelist (search/status/type/brandId/categoryId) is merged
 * OVER forced tenantId (TenantContext via ResolveVendorTenantMiddleware +
 * approved tenant_vendors row) and vendorId (authenticated vendor admin);
 * ProductFilter::categoryId() is a whereHas over the pivot, whose subquery
 * also applies Category's active scope under the vendor guard — hence the
 * active fixture categories below.
 */
class CategoryProductsVendorIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Vendor $vendor;

    private VendorAdmin $vendorAdmin;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private Category $categoryA;

    private Category $categoryB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->vendor = Vendor::create([
            'slug' => 'cat-prod-vendor',
            'email' => 'cat-prod@example.test',
            'phone' => '+6000000030',
            'is_active' => 1,
        ]);

        $role = VendorRole::create([
            'vendor_id' => $this->vendor->id,
            'permission_type' => VendorRole::PERMISSION_TYPE_ALL,
        ]);

        $this->vendorAdmin = VendorAdmin::create([
            'vendor_id' => $this->vendor->id,
            'role_id' => $role->id,
            'name' => 'Category Products Isolation Admin',
            'email' => 'cat-prod-admin@example.test',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'blocked' => 0,
        ]);

        $this->tenantA = Tenant::create([
            'code' => 'CPROD_A',
            'email' => 'cprod-a@example.test',
            'phone' => '+6100000030',
            'is_active' => 1,
        ]);

        $this->tenantB = Tenant::create([
            'code' => 'CPROD_B',
            'email' => 'cprod-b@example.test',
            'phone' => '+6100000031',
            'is_active' => 1,
        ]);

        $this->approve($this->tenantA->id);

        $this->categoryA = $this->createCategory($this->tenantA->id, 'Isolation Category A');
        $this->categoryB = $this->createCategory($this->tenantB->id, 'Isolation Category B');
    }

    private function approve(int $tenantId): void
    {
        TenantVendor::create([
            'tenant_id' => $tenantId,
            'vendor_id' => $this->vendor->id,
            'status' => TenantVendorStatus::APPROVED->value,
        ]);
    }

    private function createCategory(int $tenantId, string $name, ?int $parentId = null): Category
    {
        $category = Category::create([
            'tenant_id' => $tenantId,
            'parent_id' => $parentId,
            'is_active' => 1,
        ]);

        CategoryTranslation::create([
            'category_id' => $category->id,
            'locale' => 'en',
            'name' => $name,
            'slug' => \Str::slug($name).'-'.$category->id,
            'description' => "{$name} description",
        ]);

        return $category;
    }

    private function createProduct(int $tenantId, string $name, ?int $categoryId = null, ?int $vendorId = null): Product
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

        if ($categoryId !== null) {
            $product->categories()->attach($categoryId);
        }

        return $product;
    }

    /**
     * The request the vendor dashboard's category Products tab sends
     * (X-Tenant-ID pins the workspace; categoryId pins the category).
     */
    private function listProducts(array $query = []): TestResponse
    {
        return $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/product/products?'.http_build_query($query));
    }

    // ─── Happy path: the tab's own contract ────────────────────────────────

    public function test_category_filter_returns_only_that_categorys_products(): void
    {
        $otherCategory = $this->createCategory($this->tenantA->id, 'Isolation Category A2');

        $first = $this->createProduct($this->tenantA->id, 'Category A Sneaker', $this->categoryA->id);
        $second = $this->createProduct($this->tenantA->id, 'Category A Jersey', $this->categoryA->id);
        $this->createProduct($this->tenantA->id, 'Other Category Product', $otherCategory->id);

        $response = $this->listProducts(['categoryId' => $this->categoryA->id]);

        $response->assertOk();
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('data.pagination.total', 2);

        $ids = collect($response->json('data.data'))->pluck('id')->sort()->values()->all();

        $this->assertSame([$first->id, $second->id], $ids);
    }

    public function test_search_narrows_within_the_category(): void
    {
        $sneaker = $this->createProduct($this->tenantA->id, 'Court Sneaker', $this->categoryA->id);
        $this->createProduct($this->tenantA->id, 'Training Jersey', $this->categoryA->id);

        $response = $this->listProducts(['categoryId' => $this->categoryA->id, 'search' => 'Court Sneaker']);

        $response->assertOk();
        $response->assertJsonPath('data.pagination.total', 1);
        $response->assertJsonPath('data.data.0.id', $sneaker->id);
    }

    // ─── Vendor category payloads: readable parent contract ────────────────

    private function listCategories(): TestResponse
    {
        return $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/category/categories?per_page=100');
    }

    private function showCategory(int $id): TestResponse
    {
        return $this->actingAs($this->vendorAdmin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->getJson('/api/vendor/v1/category/categories/'.$id);
    }

    public function test_vendor_category_show_includes_parent_name(): void
    {
        $parent = $this->createCategory($this->tenantA->id, 'Payload Parent');
        $child = $this->createCategory($this->tenantA->id, 'Payload Child', $parent->id);

        $response = $this->showCategory($child->id);

        $response->assertOk();
        $response->assertJsonPath('data.parent.id', $parent->id);
        $response->assertJsonPath('data.parent.name', 'Payload Parent');
        $response->assertJsonPath('data.parent_name', 'Payload Parent');
    }

    public function test_vendor_category_show_root_has_null_parent_name(): void
    {
        $response = $this->showCategory($this->categoryA->id);

        $response->assertOk();
        $response->assertJsonPath('data.parent_name', null);
    }

    public function test_vendor_category_index_includes_parent_name(): void
    {
        $parent = $this->createCategory($this->tenantA->id, 'Index Parent');
        $child = $this->createCategory($this->tenantA->id, 'Index Child', $parent->id);

        $response = $this->listCategories();

        $response->assertOk();
        $row = collect($response->json('data.data'))->firstWhere('id', $child->id);

        $this->assertNotNull($row, 'child category missing from vendor index');
        $this->assertSame('Index Parent', $row['parent']['name']);
        $this->assertSame('Index Parent', $row['parent_name']);
    }

    // ─── Isolation: cross-tenant category products are unreachable ─────────

    public function test_cross_tenant_category_id_returns_no_products(): void
    {
        // The other tenant's category has products on its own workspace...
        $foreign = $this->createProduct($this->tenantB->id, 'Foreign Category Product', $this->categoryB->id);
        $this->assertNotNull($foreign->id);

        // ...but this vendor's token cannot reach them through the category id.
        $response = $this->listProducts(['categoryId' => $this->categoryB->id]);

        $response->assertOk();
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('data.data', []);
        $response->assertJsonPath('data.pagination.total', 0);
    }

    public function test_cross_tenant_category_id_with_search_still_returns_no_products(): void
    {
        $this->createProduct($this->tenantB->id, 'Foreign Category Product', $this->categoryB->id);

        $response = $this->listProducts([
            'categoryId' => $this->categoryB->id,
            'search' => 'Foreign Category Product',
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.data', []);
    }

    public function test_same_tenant_other_vendors_products_are_invisible(): void
    {
        $foreignVendor = Vendor::create([
            'slug' => 'cat-prod-foreign-vendor',
            'email' => 'cat-prod-foreign@example.test',
            'phone' => '+6000000031',
            'is_active' => 1,
        ]);

        $mine = $this->createProduct($this->tenantA->id, 'My Category Product', $this->categoryA->id);
        $this->createProduct($this->tenantA->id, 'Foreign Vendor Product', $this->categoryA->id, $foreignVendor->id);

        $response = $this->listProducts(['categoryId' => $this->categoryA->id]);

        $response->assertOk();
        $response->assertJsonPath('data.pagination.total', 1);
        $response->assertJsonPath('data.data.0.id', $mine->id);
    }

    public function test_cross_tenant_product_sharing_category_id_is_invisible(): void
    {
        // A row in tenant B attached to THIS tenant's category id — the tenant
        // predicate must exclude it even though the category filter matches.
        $this->createProduct($this->tenantB->id, 'Cross Tenant Row', $this->categoryA->id);

        $mine = $this->createProduct($this->tenantA->id, 'My Isolated Product', $this->categoryA->id);

        $response = $this->listProducts(['categoryId' => $this->categoryA->id]);

        $response->assertOk();
        $response->assertJsonPath('data.pagination.total', 1);
        $response->assertJsonPath('data.data.0.id', $mine->id);
    }
}
