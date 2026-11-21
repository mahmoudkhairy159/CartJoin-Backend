<?php

declare(strict_types=1);

namespace Modules\Storefront\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Brand\App\Models\Brand;
use Modules\Category\App\Models\Category;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Enums\ProductType;
use Modules\Product\App\Filters\ProductFilter;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

/**
 * Storefront shop filters: multi-value brand/vendor/category ids (single id,
 * array, comma list), OR within a filter and AND across filters, category
 * descendants, description search and junk-input tolerance.
 */
class StorefrontShopFiltersTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Brand $brandA;

    private Brand $brandB;

    private Brand $brandC;

    private Vendor $vendorA;

    private Vendor $vendorB;

    private Category $root;

    private Category $child;

    private Category $grandchild;

    private Category $other;

    private Product $rootProduct;

    private Product $grandchildProduct;

    private Product $otherProduct;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'code' => 'SHOP-FILTERS',
            'email' => 'shop-filters@example.test',
            'phone' => '+6100000990',
            'is_active' => 1,
        ]);

        $this->vendorA = $this->approvedVendor('shop-filter-vendor-a', '+6000000991');
        $this->vendorB = $this->approvedVendor('shop-filter-vendor-b', '+6000000992');

        $this->brandA = Brand::create(['tenant_id' => $this->tenant->id, 'is_active' => 1]);
        $this->brandB = Brand::create(['tenant_id' => $this->tenant->id, 'is_active' => 1]);
        $this->brandC = Brand::create(['tenant_id' => $this->tenant->id, 'is_active' => 1]);

        $this->root = Category::create(['tenant_id' => $this->tenant->id, 'is_active' => 1]);
        $this->child = Category::create(['tenant_id' => $this->tenant->id, 'parent_id' => $this->root->id, 'is_active' => 1]);
        $this->grandchild = Category::create(['tenant_id' => $this->tenant->id, 'parent_id' => $this->child->id, 'is_active' => 1]);
        $this->other = Category::create(['tenant_id' => $this->tenant->id, 'is_active' => 1]);

        $this->rootProduct = $this->product('Alpha Kettle', $this->brandA, $this->vendorA, $this->root, 'Boils water quickly.');
        $this->grandchildProduct = $this->product('Beta Toaster', $this->brandB, $this->vendorB, $this->grandchild, 'Crisp zircon-coated slots.');
        $this->otherProduct = $this->product('Gamma Lamp', $this->brandC, $this->vendorA, $this->other, 'Warm light.');
    }

    private function approvedVendor(string $slug, string $phone): Vendor
    {
        $vendor = Vendor::create(['slug' => $slug, 'email' => $slug.'@example.test', 'phone' => $phone, 'is_active' => 1]);
        TenantVendor::create([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $vendor->id,
            'status' => TenantVendorStatus::APPROVED->value,
        ]);

        return $vendor;
    }

    private function product(string $name, Brand $brand, Vendor $vendor, Category $category, string $description): Product
    {
        $sku = 'SKU-'.Str::upper(Str::slug($name));
        $product = Product::create([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $vendor->id,
            'brand_id' => $brand->id,
            'type' => ProductType::SIMPLE->value,
            'status' => ProductStatus::ACTIVE->value,
            'sku' => $sku,
            'name' => $name,
            'slug' => Str::slug($name),
            'description' => $description,
            'published_at' => now()->subDay(),
        ]);
        ProductVariant::create([
            'product_id' => $product->id,
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $vendor->id,
            'sku' => $sku.'-V1',
            'price' => 25.00,
            'is_active' => 1,
        ]);
        $product->categories()->attach($category->id);

        return $product;
    }

    private function shop(string $query): TestResponse
    {
        return $this->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->getJson('/api/user/v1/storefront/products?'.$query);
    }

    /**
     * @return list<int>
     */
    private function ids(string $query): array
    {
        $response = $this->shop($query)->assertOk();
        $ids = array_map(static fn (array $row): int => (int) $row['id'], $response->json('data.data') ?? []);
        sort($ids);

        return $ids;
    }

    /**
     * @param  list<Product>  $products
     * @return list<int>
     */
    private function expected(array $products): array
    {
        $ids = array_map(static fn (Product $p): int => (int) $p->id, $products);
        sort($ids);

        return $ids;
    }

    public function test_id_list_normalisation_accepts_scalar_array_and_comma_list_and_drops_junk(): void
    {
        $this->assertSame([5], ProductFilter::idList(5));
        $this->assertSame([5], ProductFilter::idList('5'));
        $this->assertSame([1, 2], ProductFilter::idList('1,2'));
        $this->assertSame([1, 2], ProductFilter::idList(['1', 2, '2']));
        $this->assertSame([3], ProductFilter::idList(['abc', '0', '-4', ' 3 ', ['nested'], null, true, 1.5]));
        $this->assertSame([], ProductFilter::idList('abc,,'));
        $this->assertSame([], ProductFilter::idList(null));
        $this->assertCount(ProductFilter::MAX_FILTER_IDS, ProductFilter::idList(range(1, 500)));
    }

    public function test_single_brand_id_is_unchanged(): void
    {
        $this->assertSame($this->expected([$this->grandchildProduct]), $this->ids('brandId='.$this->brandB->id));
    }

    public function test_brand_array_and_comma_list_or_within_the_filter(): void
    {
        $expected = $this->expected([$this->rootProduct, $this->grandchildProduct]);

        $this->assertSame($expected, $this->ids('brandId[]='.$this->brandA->id.'&brandId[]='.$this->brandB->id));
        $this->assertSame($expected, $this->ids('brandId='.$this->brandA->id.','.$this->brandB->id));
    }

    public function test_vendor_array_and_comma_list(): void
    {
        $this->assertSame($this->expected([$this->grandchildProduct]), $this->ids('vendorId='.$this->vendorB->id));
        $this->assertSame(
            $this->expected([$this->rootProduct, $this->grandchildProduct, $this->otherProduct]),
            $this->ids('vendorId[]='.$this->vendorA->id.'&vendorId[]='.$this->vendorB->id),
        );
    }

    public function test_different_filters_combine_with_and(): void
    {
        // vendor A has root + other; brand A or B narrows that to root only.
        $this->assertSame(
            $this->expected([$this->rootProduct]),
            $this->ids('vendorId='.$this->vendorA->id.'&brandId='.$this->brandA->id.','.$this->brandB->id),
        );
    }

    public function test_category_filter_includes_descendants_on_the_storefront(): void
    {
        $this->assertSame(
            $this->expected([$this->rootProduct, $this->grandchildProduct]),
            $this->ids('categoryId='.$this->root->id),
        );
        $this->assertSame($this->expected([$this->grandchildProduct]), $this->ids('categoryId='.$this->child->id));
        $this->assertSame(
            $this->expected([$this->grandchildProduct, $this->otherProduct]),
            $this->ids('categoryId[]='.$this->child->id.'&categoryId[]='.$this->other->id),
        );
    }

    public function test_category_filter_stays_exact_without_the_descendants_flag(): void
    {
        $ids = Product::query()->filter(['tenantId' => $this->tenant->id, 'categoryId' => $this->root->id])
            ->pluck('products.id')->map(fn ($id): int => (int) $id)->all();

        $this->assertSame([(int) $this->rootProduct->id], $ids);
    }

    public function test_search_matches_product_description(): void
    {
        $this->assertSame($this->expected([$this->grandchildProduct]), $this->ids('search=zircon'));
        $this->assertSame($this->expected([$this->rootProduct]), $this->ids('search=Kettle'));
    }

    public function test_junk_ids_are_ignored_instead_of_filtering(): void
    {
        $all = $this->expected([$this->rootProduct, $this->grandchildProduct, $this->otherProduct]);

        $this->assertSame($all, $this->ids('brandId=abc'));
        $this->assertSame($all, $this->ids('categoryId[]=x&categoryId[]=0'));
        $this->assertSame($all, $this->ids('attributeValueId=junk'));
        $this->assertSame(
            $this->expected([$this->grandchildProduct]),
            $this->ids('brandId=abc,'.$this->brandB->id.',-1'),
        );
    }

    public function test_unknown_category_returns_nothing(): void
    {
        $this->assertSame([], $this->ids('categoryId=999999'));
    }
}
