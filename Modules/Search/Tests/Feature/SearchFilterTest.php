<?php

declare(strict_types=1);

namespace Modules\Search\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Brand\App\Models\Brand;
use Modules\Category\App\Models\Category;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Enums\ProductType;
use Modules\Product\App\Models\Product;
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
            // Translated attributes; see SearchControllerTest — `slug` on its
            // own writes a translation row with a null `name`.
            'name' => $name,
            'slug' => Str::slug($name),
            'description' => $name.' description.',
            'published_at' => now()->subDay(),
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

    public function test_shop_and_search_both_match_arabic_variations_and_mixed_language_terms(): void
    {
        $translation = $this->cheapProduct->translateOrNew('ar');
        $translation->name = 'إِضَاءَة';
        $translation->slug = 'arabic-light';
        $this->cheapProduct->save();
        $query = rawurlencode('gadget اضاءة');

        self::assertSame([$this->cheapProduct->id], $this->ids($this->search('q='.$query)->assertOk()));
        self::assertSame([$this->cheapProduct->id], $this->ids($this->withHeader('X-Tenant-ID', (string) $this->tenant->id)
            ->getJson('/api/user/v1/storefront/products?search='.$query)->assertOk()));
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

    public function test_price_bounds_and_cards_share_the_requested_display_currency(): void
    {
        config(['cart.default_currency' => 'USD']);
        foreach (['USD' => 1, 'EGP' => 50] as $code => $rate) {
            $id = \DB::table('currencies')->insertGetId([
                'code' => $code, 'symbol' => $code, 'is_active' => 1,
                'exchange_rate' => $rate, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        foreach (['currencyId', 'currency_id'] as $alias) {
            $this->search("q=gadget&{$alias}={$id}&minPrice=990&maxPrice=1010")->assertOk()
                ->assertJsonCount(1, 'data.data')
                ->assertJsonPath('data.data.0.id', $this->cheapProduct->id)
                ->assertJsonPath('data.data.0.currency', 'EGP')
                ->assertJsonPath('data.data.0.price_range.min', '1000.00');
        }
    }

    public function test_malformed_currency_and_page_are_rejected_before_search(): void
    {
        $this->search('q=gadget&currency_id[]=2&page[]=1')->assertUnprocessable()
            ->assertJsonStructure(['errors' => ['currency_id', 'page']]);
    }

    public function test_unusable_price_bounds_are_not_silently_discarded(): void
    {
        $this->search('q=gadget&minPrice=1e2&maxPrice=12.345')->assertUnprocessable()
            ->assertJsonStructure(['errors' => ['minPrice', 'maxPrice']]);
    }

    public function test_price_range_filters_combine(): void
    {
        $response = $this->search('q=gadget&minPrice=10&maxPrice=50');

        $response->assertOk();
        $this->assertSame([$this->cheapProduct->id], $this->ids($response));
    }

    // ─── In stock ─────────────────────────────────────────────────────────

    public function test_in_stock_filter_excludes_variants_without_available_checkout_stock(): void
    {
        $inventory = app(InventoryServiceInterface::class);
        $location = $inventory->getDefaultLocation($this->tenant->id);
        $variant = $this->cheapProduct->variants()->where('price', '>', 0)->firstOrFail();
        $inventory->getOrCreateBalance($variant->id, $location->id, $this->tenant->id)->update(['on_hand' => 2]);
        $this->assertSame([$this->cheapProduct->id], $this->ids($this->search('q=gadget&inStock=1')));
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
        $this->search('q=gadget&brandId=1,abc')->assertUnprocessable()->assertJsonPath('statusCode', 422);
        $this->search('q=gadget&brandId[]=x')->assertUnprocessable()->assertJsonStructure(['errors' => ['brandId']]);
    }

    // ─── Multi-value ids ──────────────────────────────────────────────────

    public function test_brand_filter_accepts_array_and_comma_list(): void
    {
        $both = [$this->cheapProduct->id, $this->premiumProduct->id];
        sort($both);

        $array = $this->ids($this->search('q=gadget&brandId[]='.$this->cheapBrand->id.'&brandId[]='.$this->premiumBrand->id)->assertOk());
        $comma = $this->ids($this->search('q=gadget&brandId='.$this->cheapBrand->id.','.$this->premiumBrand->id)->assertOk());
        sort($array);
        sort($comma);

        $this->assertSame($both, $array);
        $this->assertSame($both, $comma);
    }

    public function test_category_list_and_brand_combine_conjunctively(): void
    {
        $response = $this->search('q=gadget&categoryId='.$this->cheapCategory->id.','.$this->premiumCategory->id
            .'&brandId='.$this->premiumBrand->id);

        $this->assertSame([$this->premiumProduct->id], $this->ids($response->assertOk()));
    }

    public function test_category_filter_includes_descendant_categories(): void
    {
        $parent = Category::create(['tenant_id' => $this->tenant->id, 'is_active' => 1]);
        $this->premiumCategory->update(['parent_id' => $parent->id]);

        $this->assertSame([$this->premiumProduct->id], $this->ids($this->search('q=gadget&categoryId='.$parent->id)->assertOk()));
    }
}
