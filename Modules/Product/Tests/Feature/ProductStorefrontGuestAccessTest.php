<?php

declare(strict_types=1);

namespace Modules\Product\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Enums\ProductType;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductTranslation;
use Modules\Product\App\Models\ProductVariant;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Tests\TestCase;

/**
 * REQ-035-004 — User/ProductController guest access via X-Tenant-ID header.
 *
 * Before this audit, the storefront ProductController enforced `auth:user-api`
 * in its constructor, blocking unauthenticated (guest) browsing entirely.
 * The spec requires storefront product browsing to be public — any visitor
 * with a valid X-Tenant-ID header should see that tenant's published products.
 *
 * Fix:
 *   - Removed constructor auth middleware.
 *   - `resolvedTenantId()` now: (1) reads tenant_id from the authenticated
 *     user-api guard if present, (2) falls back to a validated X-Tenant-ID
 *     header (ctype_digit, positive, tenant exists, is_active=1).
 *   - index() and show() return 404 when tenantId is null.
 *
 * This test pins:
 *   1. Guest + valid X-Tenant-ID → 200 with products.
 *   2. Guest + valid header → show returns product detail.
 *   3. Missing X-Tenant-ID → 404.
 *   4. Non-numeric X-Tenant-ID → 404.
 *   5. X-Tenant-ID for nonexistent tenant → 404.
 *   6. X-Tenant-ID for inactive tenant → 404.
 *   7. Authenticated user (user-api guard) → works via user's tenant_id.
 *   8. 404 bodies are identical (anti-enumeration).
 */
class ProductStorefrontGuestAccessTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $inactiveTenant;

    private Product $publishedProduct;

    private Product $draftProduct;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantA = Tenant::create([
            'code' => 'GUEST-A',
            'email' => 'guest-a@example.test',
            'phone' => '+6100000040',
            'is_active' => 1,
        ]);

        $this->inactiveTenant = Tenant::create([
            'code' => 'GUEST-INACTIVE',
            'email' => 'guest-inactive@example.test',
            'phone' => '+6100000041',
            'is_active' => 0,
        ]);

        $this->publishedProduct = $this->createProduct(
            'Published Product',
            'SKU-GP-001',
            ProductStatus::ACTIVE
        );

        $this->draftProduct = $this->createProduct(
            'Draft Product',
            'SKU-GP-002',
            ProductStatus::DRAFT
        );
    }

    private function createProduct(string $name, string $sku, ProductStatus $status): Product
    {
        $product = Product::create([
            'tenant_id' => $this->tenantA->id,
            'type' => ProductType::SIMPLE->value,
            'status' => $status->value,
            'sku' => $sku,
            // Storefront visibility needs more than ACTIVE: ProductFilter's
            // `published()` also wants a past `published_at` and an active
            // variant priced above zero. ProductObserver's placeholder
            // variant is priced 0.00, so a purchasable one is added below.
            'published_at' => $status === ProductStatus::ACTIVE ? now()->subDay() : null,
        ]);

        if ($status === ProductStatus::ACTIVE) {
            ProductVariant::create([
                'product_id' => $product->id,
                'tenant_id' => $this->tenantA->id,
                'sku' => $sku.'-V1',
                'price' => 19.99,
                'is_active' => 1,
            ]);
        }

        $slug = \Str::slug($name).'-'.$product->id;

        ProductTranslation::create([
            'product_id' => $product->id,
            'locale' => 'en',
            'name' => $name,
            'slug' => $slug,
            'description' => "{$name} description",
        ]);

        // `products` carries its own `slug` column alongside the translated
        // one, and User\ProductController::show() looks up the base column.
        // Astrotomic routes a `slug` assignment to the translation, so the
        // base column is written directly.
        \DB::table('products')->where('id', $product->id)->update(['slug' => $slug]);

        return $product;
    }

    private function storefrontIndex(?int $tenantId = null): TestResponse
    {
        $request = $this->getJson('/api/user/v1/product/products');

        if ($tenantId !== null) {
            $request = $this->withHeader('X-Tenant-ID', (string) $tenantId)
                ->getJson('/api/user/v1/product/products');
        }

        return $request;
    }

    private function storefrontShow(string $slug, ?int $tenantId = null): TestResponse
    {
        $uri = '/api/user/v1/product/products/'.$slug;

        if ($tenantId !== null) {
            return $this->withHeader('X-Tenant-ID', (string) $tenantId)
                ->getJson($uri);
        }

        return $this->getJson($uri);
    }

    // ─── Guest access (happy path) ─────────────────────────────────────────

    public function test_store_selection_precedes_filter_validation_and_paging_is_bounded(): void
    {
        $path = '/api/user/v1/product/products';
        $malformed = '?search[]=bad&brandId[][]=1&inStock=maybe&sort[]=bad&minPrice[]=0&page[]=1&per_page=0';
        $this->getJson($path.$malformed)->assertNotFound();
        $headers = ['X-Tenant-ID' => (string) $this->tenantA->id];
        $this->getJson($path.$malformed, $headers)->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonStructure(['errors' => ['search', 'brandId', 'inStock', 'sort', 'minPrice', 'page', 'per_page']]);
        $this->getJson($path.'?tenantId=999999&published=0', $headers)
            ->assertOk()->assertJsonPath('data.pagination.per_page', 12)
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.id', $this->publishedProduct->id);
        $this->getJson($path.'?categoryId=1,2&brandId[]=3&vendorId=4&sort=newest&inStock=off&perPage=150', $headers)
            ->assertOk()->assertJsonPath('data.pagination.per_page', 100);
    }

    public function test_product_currency_selection_is_scalar_and_scoped(): void
    {
        $path = '/api/user/v1/product/products';
        $slug = $this->publishedProduct->translations()->where('locale', 'en')->value('slug');
        $this->getJson($path.'?currency_id[]=1')->assertNotFound();
        $this->withHeader('X-Tenant-ID', (string) $this->tenantA->id);
        $this->getJson($path.'?currency_id[]=1')->assertUnprocessable();
        $this->getJson($path.'/'.$slug.'?currency_id[]=1')->assertUnprocessable();
        $this->getJson($path.'/absent?currency_id[]=1')->assertNotFound();
    }

    public function test_display_currency_and_price_filters_use_the_same_rate(): void
    {
        config(['cart.default_currency' => 'USD']);
        foreach (['USD' => 1, 'EGP' => 50] as $code => $rate) {
            $currencyId = \DB::table('currencies')->insertGetId([
                'code' => $code, 'symbol' => $code, 'is_active' => 1,
                'exchange_rate' => $rate, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->withHeader('X-Tenant-ID', (string) $this->tenantA->id);
        foreach (['currency_id', 'currencyId'] as $alias) {
            $path = '/api/user/v1/product/products?'.$alias.'='.$currencyId;
            $this->getJson($path.'&minPrice=990&maxPrice=1000')->assertOk()
                ->assertJsonCount(1, 'data.data')
                ->assertJsonPath('data.data.0.currency', 'EGP')
                ->assertJsonPath('data.data.0.price_range.min', '999.50');
            $this->getJson($path.'&maxPrice=25')->assertOk()->assertJsonCount(0, 'data.data');
        }
    }

    public function test_guest_with_valid_tenant_header_sees_products(): void
    {
        $response = $this->storefrontIndex($this->tenantA->id);

        $response->assertOk();
        $response->assertJsonPath('success', true);
    }

    public function test_scoped_storefront_show_hides_foreign_and_draft_products(): void
    {
        $foreign = Tenant::factory()->create(['is_active' => 1]);
        $publishedSlug = $this->publishedProduct->translations()->where('locale', 'en')->value('slug');
        $draftSlug = $this->draftProduct->translations()->where('locale', 'en')->value('slug');

        $this->storefrontShow($publishedSlug, $foreign->id)->assertNotFound();
        $this->storefrontShow($draftSlug, $this->tenantA->id)->assertNotFound();
        $this->storefrontShow($publishedSlug, $this->tenantA->id)->assertOk()->assertJsonPath('data.id', $this->publishedProduct->id);
    }

    public function test_guest_show_with_valid_tenant_header_returns_product(): void
    {
        $this->publishedProduct->translateOrNew('ar')->fill(['name' => 'منتج منشور', 'slug' => 'published-product-ar']);
        $this->publishedProduct->save();
        $slug = $this->publishedProduct->translations()->where('locale', 'en')->value('slug');

        $response = $this->storefrontShow($slug, $this->tenantA->id);

        $response->assertOk();
        $response->assertJsonPath('data.id', $this->publishedProduct->id);
        $response->assertJsonPath('data.name', 'Published Product');

        $this->getJson('/api/user/v1/product/products/'.$slug, ['Accept-Language' => 'ar-EG'])
            ->assertOk()
            ->assertJsonPath('data.name', 'منتج منشور');
    }

    // ─── Missing/invalid header → 404 ─────────────────────────────────────

    public function test_guest_without_tenant_header_returns_404(): void
    {
        // No X-Tenant-ID header at all.
        $response = $this->getJson('/api/user/v1/product/products');

        $response->assertNotFound();
    }

    public function test_guest_with_non_numeric_tenant_header_returns_404(): void
    {
        $response = $this->withHeader('X-Tenant-ID', 'abc')
            ->getJson('/api/user/v1/product/products');

        $response->assertNotFound();
    }

    public function test_guest_with_nonexistent_tenant_header_returns_404(): void
    {
        $response = $this->withHeader('X-Tenant-ID', '999999')
            ->getJson('/api/user/v1/product/products');

        $response->assertNotFound();
    }

    public function test_guest_with_inactive_tenant_header_returns_404(): void
    {
        $response = $this->storefrontIndex($this->inactiveTenant->id);

        $response->assertNotFound();
    }

    // ─── Authenticated user (user-api guard) ───────────────────────────────

    public function test_authenticated_user_browses_the_explicit_request_store(): void
    {
        $user = User::create([
            'name' => 'Storefront User',
            'email' => 'storefront@example.test',
            'password' => 'Sup3rSecret!1',
            'tenant_id' => $this->tenantA->id,
            'is_active' => 1,
            'blocked' => 0,
        ]);

        $response = $this->actingAs($user, 'user-api')
            ->getJson('/api/user/v1/product/products', ['X-Tenant-ID' => $this->tenantA->id]);

        $response->assertOk();
    }

    // ─── Anti-enumeration ─────────────────────────────────────────────────

    public function test_404_body_is_identical_for_missing_and_invalid_header(): void
    {
        $missing = $this->getJson('/api/user/v1/product/products');

        $invalid = $this->withHeader('X-Tenant-ID', 'abc')
            ->getJson('/api/user/v1/product/products');

        $this->assertSame(404, $missing->getStatusCode());
        $this->assertSame(404, $invalid->getStatusCode());
        $this->assertSame($missing->json(), $invalid->json());
    }
}
