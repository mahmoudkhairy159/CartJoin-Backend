<?php

declare(strict_types=1);

namespace Modules\Seo\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\Product;
use Modules\Seo\App\Contracts\SeoServiceInterface;
use Modules\Seo\App\Contracts\SitemapGeneratorServiceInterface;
use Modules\Seo\App\Enums\SeoEntityType;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantSetting;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

/**
 * REQ-072-002 — sitemap excludes noindex + vendor-suspended-on-this-tenant
 * entities, and writes per-tenant files keyed on `tenant.code`.
 */
final class SitemapGenerationTest extends TestCase
{
    use RefreshDatabase;

    private SitemapGeneratorServiceInterface $generator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->generator = app(SitemapGeneratorServiceInterface::class);
        Storage::fake('local');
    }

    public function test_a_noindex_product_is_excluded_from_the_sitemap(): void
    {
        [$tenant, $included, $excluded] = $this->seedTenantWithTwoProducts();

        // Flag the "excluded" product noindex.
        $this->generator->generateSitemap((int) $tenant->id); // first ensure dir exists
        app(SeoServiceInterface::class)->updateMeta(
            SeoEntityType::PRODUCT,
            (int) $excluded->id,
            (int) $tenant->id,
            ['noindex' => true],
        );

        $this->generator->generateSitemap((int) $tenant->id);

        $productsXml = $this->generator->read((int) $tenant->id, 'products');

        $this->assertStringContainsString('/product/'.$included->slug, $productsXml);
        $this->assertStringNotContainsString('/product/'.$excluded->slug, $productsXml);
    }

    public function test_a_vendor_suspended_on_this_tenant_is_excluded_but_still_appears_where_approved(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();
        $vendor = Vendor::factory()->create();

        // Same vendor linked to both tenants: APPROVED on A, SUSPENDED on B.
        TenantVendor::create([
            'tenant_id' => $tenantA->id, 'vendor_id' => $vendor->id,
            'status' => TenantVendorStatus::APPROVED->value,
        ]);
        TenantVendor::create([
            'tenant_id' => $tenantB->id, 'vendor_id' => $vendor->id,
            'status' => TenantVendorStatus::SUSPENDED->value,
        ]);

        $productOnA = $this->createPublishedProduct((int) $tenantA->id, (int) $vendor->id, 'on-a');
        $productOnB = $this->createPublishedProduct((int) $tenantB->id, (int) $vendor->id, 'on-b');

        $this->generator->generateSitemap((int) $tenantA->id);
        $this->generator->generateSitemap((int) $tenantB->id);

        $xmlA = $this->generator->read((int) $tenantA->id, 'products');
        $xmlB = $this->generator->read((int) $tenantB->id, 'products');

        // The vendor is APPROVED on A → product appears in A's sitemap.
        $this->assertStringContainsString('/product/'.$productOnA->slug, $xmlA);
        // The vendor is SUSPENDED on B → product does NOT appear in B's sitemap.
        $this->assertStringNotContainsString('/product/'.$productOnB->slug, $xmlB);
    }

    public function test_sitemap_index_and_sub_files_are_written_under_tenant_code_directory(): void
    {
        $tenant = Tenant::factory()->create();

        $this->generator->generateSitemap((int) $tenant->id);

        $disk = Storage::disk('local');
        $directory = "sitemaps/{$tenant->code}";
        $version = json_decode($disk->get($directory.'/current.json'), true, flags: JSON_THROW_ON_ERROR)['version'];
        $generation = $directory.'/versions/'.$version;
        $this->assertTrue($disk->exists($generation.'/sitemap.xml'));
        $this->assertTrue($disk->exists($generation.'/sitemap-products.xml'));
        $this->assertTrue($disk->exists($generation.'/sitemap-categories.xml'));
        $this->assertTrue($disk->exists($generation.'/sitemap-pages.xml'));
        $this->assertTrue($disk->exists($generation.'/sitemap-brands.xml'));
    }

    public function test_robots_uses_custom_override_when_present(): void
    {
        $tenant = Tenant::factory()->create();
        // Provisioning already gives a tenant its settings row, and
        // `tenant_settings.tenant_id` is unique.
        TenantSetting::updateOrCreate(
            ['tenant_id' => $tenant->id],
            ['seo_robots_custom' => "User-agent: *\nDisallow: /private"],
        );

        $robots = $this->generator->getRobotsContent((int) $tenant->id);

        $this->assertStringContainsString('Disallow: /private', $robots);
    }

    public function test_host_robots_revalidates_and_a_saved_change_replaces_the_old_etag(): void
    {
        $tenant = Tenant::factory()->create();
        $host = 'robots-store.example.test';
        config(['tenancy.storefront_channel_hosts' => [$host => $tenant->id]]);
        $url = 'https://'.$host.'/robots.txt';
        $first = $this->get($url)->assertOk();
        $etag = $first->headers->get('ETag');
        $this->assertNotNull($etag);
        $this->assertTrue($first->headers->hasCacheControlDirective('no-cache'));

        $this->get($url, ['If-None-Match' => $etag])->assertNotModified();
        TenantSetting::query()->where('tenant_id', $tenant->id)->firstOrFail()
            ->update(['seo_robots_custom' => "User-agent: *\nDisallow: /private"]);
        $updated = $this->get($url, ['If-None-Match' => $etag])->assertOk()->assertSee('Disallow: /private');
        $this->assertNotSame($etag, $updated->headers->get('ETag'));
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * @return array{0:Tenant,1:Product,2:Product}
     */
    private function seedTenantWithTwoProducts(): array
    {
        $tenant = Tenant::factory()->create();
        $included = $this->createPublishedProduct((int) $tenant->id, null, 'incl');
        $excluded = $this->createPublishedProduct((int) $tenant->id, null, 'excl');

        return [$tenant, $included, $excluded];
    }

    private function createPublishedProduct(int $tenantId, ?int $vendorId, string $slugSuffix): Product
    {
        $product = Product::create([
            'tenant_id' => $tenantId,
            'vendor_id' => $vendorId,
            'type' => 1, // SIMPLE
            'status' => ProductStatus::ACTIVE->value,
            'sku' => 'SKU-seo-'.$slugSuffix.'-'.uniqid(),
            'slug' => 'prod-'.$slugSuffix.'-'.uniqid(),
            // `name` is translated and NOT NULL: a `slug` on its own
            // writes a translation row with a null name.
            'name' => 'Product '.uniqid(),
            'is_featured' => 0,
            'sort_order' => 0,
            'published_at' => now(),
        ]);

        // scopePublished requires an active variant with price > 0.
        \DB::table('product_variants')->insert([
            'product_id' => $product->id,
            'tenant_id' => $tenantId,
            'sku' => 'VAR-seo-'.$slugSuffix.'-'.uniqid(),
            'price' => 19.99,
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $product;
    }
}
