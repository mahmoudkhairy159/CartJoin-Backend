<?php

declare(strict_types=1);

namespace Modules\Seo\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Currency\App\Models\Currency;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\Product;
use Modules\Seo\App\Contracts\SeoServiceInterface;
use Modules\Seo\App\Contracts\SeoStructuredDataServiceInterface;
use Modules\Seo\App\Enums\SeoEntityType;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantSetting;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Tests\TestCase;

/**
 * REQ-072-005 — JSON-LD structured data + meta defaults.
 *
 * Two properties:
 *   1. `getMeta()` always returns a complete block, deriving sensible
 *      defaults from the entity when no override exists.
 *   2. `forProductJsonLd()` `offers.price` is the product's minimum active
 *      variant price (decimal:2 string), omitted when no salable variant.
 */
final class StructuredDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_get_meta_returns_a_complete_block_with_defaults_when_no_override_exists(): void
    {
        $tenant = Tenant::factory()->create();
        $product = $this->createProduct((int) $tenant->id, 'Default-Title');

        $meta = app(SeoServiceInterface::class)->getMeta(
            SeoEntityType::PRODUCT,
            (int) $product->id,
            (int) $tenant->id,
        );

        // Block is complete — every key present, sensible defaults derived.
        $this->assertArrayHasKey('title', $meta);
        $this->assertArrayHasKey('description', $meta);
        $this->assertArrayHasKey('noindex', $meta);
        $this->assertArrayHasKey('canonical_url', $meta);
        $this->assertArrayHasKey('og_image', $meta);
        $this->assertFalse($meta['noindex']);
        $this->assertNull($meta['override_id']); // no override row
        $this->assertNotEmpty($meta['title'], 'Default title must be derived from the product, not empty.');
    }

    public function test_get_meta_returns_the_explicit_override_when_one_exists(): void
    {
        $tenant = Tenant::factory()->create();
        $product = $this->createProduct((int) $tenant->id, 'Original');
        $service = app(SeoServiceInterface::class);

        $service->updateMeta(SeoEntityType::PRODUCT, (int) $product->id, (int) $tenant->id, [
            'title' => 'My Override Title',
            'noindex' => true,
        ]);

        $meta = $service->getMeta(SeoEntityType::PRODUCT, (int) $product->id, (int) $tenant->id);

        $this->assertSame('My Override Title', $meta['title']);
        $this->assertTrue($meta['noindex']);
        $this->assertNotNull($meta['override_id']);
    }

    public function test_scoped_product_preview_uses_the_requested_locale_and_hides_another_stores_product(): void
    {
        $tenant = Tenant::factory()->create();
        $role = TenantRole::create([
            'tenant_id' => $tenant->id,
            'permission_type' => TenantRole::PERMISSION_TYPE_CUSTOM,
            'permissions' => ['seo.meta.manage'],
        ]);
        $editor = TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id]);
        $own = $this->createProduct($tenant->id, 'own');
        $own->translateOrNew('ar')->fill(['name' => 'منتج خاص', 'slug' => 'seo-product-ar']);
        $own->save();
        $foreign = $this->createProduct(Tenant::factory()->create()->id, 'foreign');
        $path = '/api/tenant/v1/seo/meta/product/';
        $this->actingAs($editor, 'tenant-api');
        $this->getJson($path.$own->id.'?locale=ar')->assertOk()
            ->assertJsonPath('data.json_ld.name', 'منتج خاص')
            ->assertJsonPath('data.json_ld.sku', $own->sku);
        $this->getJson($path.$foreign->id)->assertNotFound();
        $this->putJson($path.$foreign->id, ['title' => 'Foreign'])->assertNotFound();
    }

    public function test_product_json_ld_price_is_the_minimum_active_variant_price(): void
    {
        config(['cart.default_currency' => 'USD']);
        Currency::factory()->usd()->create();
        $payable = Currency::factory()->create(['code' => 'EGP']);
        $tenant = Tenant::factory()->create();
        TenantSetting::query()->where('tenant_id', $tenant->id)->update(['currency_id' => $payable->id]);
        $product = $this->createProduct((int) $tenant->id, 'Priced Product');

        // Three variants: the cheapest active one (19.99) should win.
        $this->addVariant((int) $product->id, (int) $tenant->id, 199.99);
        $this->addVariant((int) $product->id, (int) $tenant->id, 19.99);
        $this->addVariant((int) $product->id, (int) $tenant->id, 49.99, active: false); // inactive

        $ld = app(SeoStructuredDataServiceInterface::class)->forProductJsonLd($product->fresh()->load('variants'));

        $this->assertSame('Product', $ld['@type']);
        $this->assertArrayHasKey('offers', $ld);
        $this->assertSame('19.99', $ld['offers']['price'], 'offers.price must be the min active variant price.');
        $this->assertSame('USD', $ld['offers']['priceCurrency']);
    }

    public function test_product_json_ld_omits_offers_when_no_salable_variant(): void
    {
        $tenant = Tenant::factory()->create();
        $product = $this->createProduct((int) $tenant->id, 'No Variants');

        $ld = app(SeoStructuredDataServiceInterface::class)->forProductJsonLd($product->fresh()->load('variants'));

        $this->assertArrayNotHasKey('offers', $ld, 'offers must be omitted when no active variant with price > 0.');
    }

    public function test_breadcrumb_json_ld_has_incrementing_positions(): void
    {
        $ld = app(SeoStructuredDataServiceInterface::class)->forBreadcrumbJsonLd([
            ['name' => 'Home', 'url' => 'https://shop.test/'],
            ['name' => 'Category', 'url' => 'https://shop.test/cat'],
            ['name' => 'Product'],
        ]);

        $this->assertSame('BreadcrumbList', $ld['@type']);
        $this->assertCount(3, $ld['itemListElement']);
        $this->assertSame(1, $ld['itemListElement'][0]['position']);
        $this->assertSame(3, $ld['itemListElement'][2]['position']);
        $this->assertSame('Product', $ld['itemListElement'][2]['name']);
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function createProduct(int $tenantId, string $slugSuffix): Product
    {
        return Product::create([
            'tenant_id' => $tenantId,
            'vendor_id' => null,
            'type' => 1,
            'status' => ProductStatus::ACTIVE->value,
            'sku' => 'SKU-sd-'.uniqid(),
            'slug' => 'sd-'.slugify($slugSuffix).'-'.uniqid(),
            // `name` is translated and NOT NULL: a `slug` on its own
            // writes a translation row with a null name.
            'name' => 'Product '.uniqid(),
            'is_featured' => 0,
            'sort_order' => 0,
            'published_at' => now(),
        ]);
    }

    private function addVariant(int $productId, int $tenantId, float $price, bool $active = true): void
    {
        \DB::table('product_variants')->insert([
            'product_id' => $productId,
            'tenant_id' => $tenantId,
            'sku' => 'VAR-sd-'.uniqid(),
            'price' => $price,
            'is_active' => $active ? 1 : 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}

if (! function_exists('Modules\Seo\Tests\Feature\slugify')) {
    function slugify(string $value): string
    {
        return strtolower(preg_replace('/[^A-Za-z0-9]+/', '-', $value));
    }
}
