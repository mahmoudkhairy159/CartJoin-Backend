<?php

declare(strict_types=1);

namespace Modules\Search\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Brand\App\Models\Brand;
use Modules\Category\App\Models\Category;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Enums\ProductType;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductTranslation;
use Modules\Product\App\Models\ProductVariant;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

/**
 * REQ-037-002 — each search filter dimension, in isolation and combined.
 *
 * Both fixtures match the keyword "gadget", so any narrowing observed here is
 * the filter under test rather than the keyword.
 */
class SearchFilterTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Brand $cheapBrand;

    private Brand $premiumBrand;

    private Category $cheapCategory;

    private Category $premiumCategory;

    private Product $cheapProduct;

    private Product $premiumProduct;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'code' => 'FILTER-TENANT',
            'email' => 'filter-tenant@example.test',
            'phone' => '+6100000200',
            'is_active' => 1,
        ]);

        $this->cheapBrand = Brand::create(['tenant_id' => $this->tenant->id, 'is_active' => 1]);
        $this->premiumBrand = Brand::create(['tenant_id' => $this->tenant->id, 'is_active' => 1]);

        $this->cheapCategory = Category::create(['tenant_id' => $this->tenant->id, 'is_active' => 1]);
        $this->premiumCategory = Category::create(['tenant_id' => $this->tenant->id, 'is_active' => 1]);

        $this->cheapProduct = $this->createProduct(
            name: 'Budget Gadget',
            sku: 'SKU-FILTER-1',
            brand: $this->cheapBrand,
            category: $this->cheapCategory,
            price: 20.00,
        );

        $this->premiumProduct = $this->createProduct(
            name: 'Premium Gadget',
            sku: 'SKU-FILTER-2',
            brand: $this->premiumBrand,
            category: $this->premiumCategory,
            price: 200.00,
        );
    }

    private function createProduct(
        string $name,
        string $sku,
        Brand $brand,
        Category $category,
        float $price,
    ): Product {
        $product = Product::create([
            'tenant_id' => $this->tenant->id,
            'brand_id' => $brand->id,
            'type' => ProductType::SIMPLE->value,
            'status' => ProductStatus::ACTIVE->value,
            'sku' => $sku,
            'slug' => Str::slug($name),
            'published_at' => now()->subDay(),
        ]);

        ProductTranslation::create([
            'product_id' => $product->id,
            'locale' => 'en',
            'name' => $name,
            'slug' => Str::slug($name),
            'description' => $name.' description.',
        ]);

        ProductVariant::create([
            'product_id' => $product->id,
            'tenant_id' => $this->tenant->id,
            'sku' => $sku.'-V1',
            'price' => $price,
            'is_active' => 1,
        ]);

        $product->categories()->attach($category->id);

        return $product;
    }

    private function search(string $queryString): TestResponse
    {
        return $this->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->getJson('/api/user/v1/search/products?'.$queryString);
    }

    /**
     * ApiResponseTrait nests the collection under `data`, and
     * ProductCollection adds its own `data`/`pagination` keys inside that.
     *
     * @return array<int, int>
     */
    private function ids(TestResponse $response): array
    {
        return array_map(
            static fn (array $row): int => (int) $row['id'],
            $response->json('data.data') ?? []
        );
    }

    // ─── Baseline ─────────────────────────────────────────────────────────

    public function test_keyword_alone_returns_both_products(): void
    {
        $response = $this->search('q=gadget');

        $response->assertOk();
        $ids = $this->ids($response);

        $this->assertContains($this->cheapProduct->id, $ids);
        $this->assertContains($this->premiumProduct->id, $ids);
    }

    // ─── Brand ────────────────────────────────────────────────────────────

    public function test_brand_filter_narrows_results(): void
    {
        $response = $this->search('q=gadget&brandId='.$this->premiumBrand->id);

        $response->assertOk();
        $this->assertSame([$this->premiumProduct->id], $this->ids($response));
    }

    // ─── Category ─────────────────────────────────────────────────────────

    public function test_category_filter_narrows_results(): void
    {
        $response = $this->search('q=gadget&categoryId='.$this->cheapCategory->id);

        $response->assertOk();
        $this->assertSame([$this->cheapProduct->id], $this->ids($response));
    }

    // ─── Price range ──────────────────────────────────────────────────────

    public function test_min_price_filter_excludes_cheaper_products(): void
    {
        $response = $this->search('q=gadget&minPrice=100');

        $response->assertOk();
        $this->assertSame([$this->premiumProduct->id], $this->ids($response));
    }

    public function test_max_price_filter_excludes_pricier_products(): void
    {
        $response = $this->search('q=gadget&maxPrice=100');

        $response->assertOk();
        $this->assertSame([$this->cheapProduct->id], $this->ids($response));
    }

    public function test_price_range_filters_combine(): void
    {
        $response = $this->search('q=gadget&minPrice=10&maxPrice=50');

        $response->assertOk();
        $this->assertSame([$this->cheapProduct->id], $this->ids($response));
    }

    // ─── In stock ─────────────────────────────────────────────────────────

    /**
     * ProductFilter::inStock() ignores its argument and narrows to products
     * with an active variant — which the forced `published` filter already
     * requires. Until Inventory lands, inStock is therefore a no-op here, and
     * this test pins that documented behavior rather than an aspiration.
     */
    public function test_in_stock_filter_is_currently_a_no_op(): void
    {
        $withFlag = $this->ids($this->search('q=gadget&inStock=1'));
        $withoutFlag = $this->ids($this->search('q=gadget'));

        $this->assertSame($withoutFlag, $withFlag);
    }

    public function test_in_stock_false_does_not_narrow_results(): void
    {
        $response = $this->search('q=gadget&inStock=0');

        $response->assertOk();
        $this->assertCount(2, $this->ids($response));
    }

    // ─── Combined ─────────────────────────────────────────────────────────

    public function test_filters_combine_conjunctively(): void
    {
        $response = $this->search(
            'q=gadget&brandId='.$this->cheapBrand->id.'&categoryId='.$this->cheapCategory->id.'&maxPrice=50'
        );

        $response->assertOk();
        $this->assertSame([$this->cheapProduct->id], $this->ids($response));
    }

    public function test_contradictory_filters_return_empty_set(): void
    {
        $response = $this->search(
            'q=gadget&brandId='.$this->cheapBrand->id.'&minPrice=100'
        );

        $response->assertOk();
        $this->assertSame([], $this->ids($response));
    }

    // ─── Pagination envelope ──────────────────────────────────────────────

    public function test_search_respects_per_page_parameter(): void
    {
        $response = $this->search('q=gadget&per_page=1');

        $response->assertOk();
        $response->assertJsonStructure(['data' => ['data', 'pagination'], 'success', 'statusCode']);
        $this->assertCount(1, $this->ids($response));
        $this->assertSame(2, $response->json('data.pagination.total'));
    }

    public function test_invalid_filter_values_are_rejected(): void
    {
        $this->search('q=gadget&minPrice=abc')->assertUnprocessable();
        $this->search('q=gadget&categoryId=abc')->assertUnprocessable();
        $this->search('q=gadget&per_page=9999')->assertUnprocessable();
    }
}
