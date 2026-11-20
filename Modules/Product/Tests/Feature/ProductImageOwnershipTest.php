<?php

declare(strict_types=1);

namespace Modules\Product\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Modules\Core\App\Services\ResponsiveImageService;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Enums\ProductType;
use Modules\Product\App\Jobs\GenerateProductImageVariants;
use Modules\Product\App\Jobs\ImportSeedProductImage;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductImage;
use Modules\Product\App\Models\ProductTranslation;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Tests\TestCase;

/**
 * REQ-035-003 (HIGH) — ProductImage IDOR prevention
 *
 * Before this audit, `ProductImageController@delete()` accepted only
 * `{imageId}` and forwarded directly to `ProductMediaService::delete()`,
 * which never verified the image belonged to the supplied product. An
 * authenticated tenant-admin could delete any product's images by supplying
 * the target image's ID.
 *
 * Fix: controller routes now include `{productId}`; the service's
 * `delete(int $productId, int $imageId)` verifies
 * `(int) $image->product_id === $productId` before acting.
 *
 * This test pins:
 *   1. delete with matching product_id/image_id → 200.
 *   2. delete with mismatched IDs → 404 (image untouched).
 *   3. image from other tenant → 404 (cross-tenant isolation).
 *   4. nonexistent image → 404.
 *   5. promote-next-primary behavior preserved on ownership-verified delete.
 */
class ProductImageOwnershipTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private TenantAdmin $tenantAdmin;

    private Product $productA;

    private Product $productB;

    private ProductImage $imageA1;

    private ProductImage $imageA2;

    private ProductImage $imageB1;

    public function test_product_cover_and_gallery_persist_webp_sources_and_ignore_an_old_path(): void
    {
        if (! function_exists('imagewebp')) {
            $this->markTestSkipped('GD WebP is unavailable.');
        }

        $storage = Storage::fake('s3');
        $bytes = UploadedFile::fake()->image('product.jpg', 1200, 800)->getContent();
        $cover = 'products/cover.jpg';
        $storage->put($cover, $bytes);
        $storage->put($this->imageA1->path, $bytes);
        $this->productA->update(['image' => $cover]);
        $service = app(ResponsiveImageService::class);

        $coverJob = new GenerateProductImageVariants($this->tenant->id, $this->productA->id, $cover);
        $coverJob->handle($service);
        (new GenerateProductImageVariants($this->tenant->id, $this->productA->id, $this->imageA1->path, $this->imageA1->id))
            ->handle($service);

        $this->assertSame([320, 768, 1200], array_column($this->productA->fresh()->storedImageVariants(), 'width'));
        $this->assertSame([320, 768, 1200], array_column($this->imageA1->fresh()->storedImageVariants(), 'width'));
        $this->assertSame('image/webp', getimagesizefromstring($storage->get($cover))['mime']);
        $this->assertSame('image/webp', getimagesizefromstring($storage->get($this->imageA1->path))['mime']);

        $this->productA->update(['image' => 'products/replacement.jpg']);
        $coverJob->handle($service);
        $this->assertSame([], $this->productA->fresh()->storedImageVariants());
    }

    public function test_seed_import_uses_the_same_variants_without_overwriting_a_replaced_cover(): void
    {
        if (! function_exists('imagewebp')) {
            $this->markTestSkipped('GD WebP is unavailable.');
        }

        $storage = Storage::fake('s3');
        $bytes = UploadedFile::fake()->image('product.jpg', 1000, 700)->getContent();
        $url = 'https://images.unsplash.com/photo-1592750475338-74b7b21085ab?auto=format&fit=crop&w=1200&q=80';
        Http::fake(function ($request, $options) use ($url, $bytes) {
            $this->assertSame($url, $request->url());
            $this->assertFalse($options['allow_redirects']);
            fwrite($options['sink'], $bytes);

            return Http::response($bytes, 200, ['Content-Type' => 'image/jpeg']);
        });
        $this->productA->update(['image' => 'products/new-cover.jpg']);
        $this->imageA1->update(['path' => $url]);

        (new ImportSeedProductImage($this->tenant->id, $this->productA->id, $this->imageA1->id, $url))
            ->handle(app(ResponsiveImageService::class));

        $path = ImportSeedProductImage::destination($url, $this->imageA1->id, gallery: true);
        $this->assertSame('products/new-cover.jpg', $this->productA->fresh()->image);
        $this->assertSame($path, $this->imageA1->fresh()->path);
        $this->assertSame([320, 768, 1000], array_column($this->imageA1->fresh()->storedImageVariants(), 'width'));
        $this->assertSame('image/webp', getimagesizefromstring($storage->get($path))['mime']);
    }

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('s3');

        $this->tenant = Tenant::create([
            'code' => 'IMG-OWN',
            'email' => 'img-own@example.test',
            'phone' => '+6100000030',
            'is_active' => 1,
        ]);

        $role = TenantRole::create([
            'tenant_id' => $this->tenant->id,
            'permission_type' => TenantRole::PERMISSION_TYPE_ALL,
        ]);

        $this->tenantAdmin = TenantAdmin::factory()->create([
            'tenant_id' => $this->tenant->id,
            'role_id' => $role->id,
            'name' => 'Image Owner Admin',
            'email' => 'img-own-admin@example.test',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'blocked' => 0,
        ]);

        $this->productA = $this->createProduct('Product A', 'SKU-IA-001');
        $this->productB = $this->createProduct('Product B', 'SKU-IB-001');

        // Product A: two images, first is primary.
        $this->imageA1 = ProductImage::create([
            'product_id' => $this->productA->id,
            'path' => 'products/test/img-a1.jpg',
            'alt_text' => 'Product A Image 1',
            'sort_order' => 1,
            'is_primary' => 1,
        ]);

        $this->imageA2 = ProductImage::create([
            'product_id' => $this->productA->id,
            'path' => 'products/test/img-a2.jpg',
            'alt_text' => 'Product A Image 2',
            'sort_order' => 2,
            'is_primary' => 0,
        ]);

        // Product B: one image.
        $this->imageB1 = ProductImage::create([
            'product_id' => $this->productB->id,
            'path' => 'products/test/img-b1.jpg',
            'alt_text' => 'Product B Image 1',
            'sort_order' => 1,
            'is_primary' => 1,
        ]);
    }

    private function createProduct(string $name, string $sku): Product
    {
        $product = Product::create([
            'tenant_id' => $this->tenant->id,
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

    // ─── Matching IDs (happy path) ─────────────────────────────────────────

    public function test_delete_with_matching_product_and_image_returns_200(): void
    {
        $response = $this->actingAs($this->tenantAdmin, 'tenant-api')
            ->deleteJson("/api/tenant/v1/product/products/{$this->productA->id}/images/{$this->imageA2->id}");

        $response->assertOk();
        $this->assertDatabaseMissing('product_images', [
            'id' => $this->imageA2->id,
        ]);
    }

    public function test_delete_primary_image_promotes_next_image(): void
    {
        // Deleting the primary image should promote imageA2 to primary.
        $response = $this->actingAs($this->tenantAdmin, 'tenant-api')
            ->deleteJson("/api/tenant/v1/product/products/{$this->productA->id}/images/{$this->imageA1->id}");

        $response->assertOk();
        $this->assertDatabaseMissing('product_images', [
            'id' => $this->imageA1->id,
        ]);

        // imageA2 should now be primary.
        $this->assertDatabaseHas('product_images', [
            'id' => $this->imageA2->id,
            'is_primary' => 1,
        ]);
    }

    // ─── Mismatched IDs (IDOR prevention) ─────────────────────────────────

    public function test_delete_with_mismatched_product_and_image_returns_404(): void
    {
        // imageB1 belongs to productB, but we pass productA's ID.
        $response = $this->actingAs($this->tenantAdmin, 'tenant-api')
            ->deleteJson("/api/tenant/v1/product/products/{$this->productA->id}/images/{$this->imageB1->id}");

        $response->assertNotFound();

        // imageB1 must remain untouched.
        $this->assertDatabaseHas('product_images', [
            'id' => $this->imageB1->id,
            'product_id' => $this->productB->id,
        ]);
    }

    // ─── Cross-tenant isolation ───────────────────────────────────────────

    public function test_image_from_other_tenant_returns_404(): void
    {
        $otherTenant = Tenant::create([
            'code' => 'IMG-OTHER',
            'email' => 'img-other@example.test',
            'phone' => '+6100000031',
            'is_active' => 1,
        ]);

        $otherProduct = Product::create([
            'tenant_id' => $otherTenant->id,
            'type' => ProductType::SIMPLE->value,
            'status' => ProductStatus::ACTIVE->value,
            'sku' => 'SKU-OTHER-IMG-001',
        ]);

        ProductTranslation::create([
            'product_id' => $otherProduct->id,
            'locale' => 'en',
            'name' => 'Other Tenant Product',
            'slug' => 'other-img-product-'.$otherProduct->id,
            'description' => 'Other description',
        ]);

        $otherImage = ProductImage::create([
            'product_id' => $otherProduct->id,
            'path' => 'products/test/other-img.jpg',
            'alt_text' => 'Other Image',
            'sort_order' => 1,
            'is_primary' => 1,
        ]);

        // Use productA's ID (same tenant) but otherImage's ID (different tenant).
        $response = $this->actingAs($this->tenantAdmin, 'tenant-api')
            ->deleteJson("/api/tenant/v1/product/products/{$this->productA->id}/images/{$otherImage->id}");

        $response->assertNotFound();

        $this->assertDatabaseHas('product_images', [
            'id' => $otherImage->id,
        ]);
    }

    // ─── Nonexistent IDs ───────────────────────────────────────────────────

    public function test_delete_nonexistent_image_returns_404(): void
    {
        $response = $this->actingAs($this->tenantAdmin, 'tenant-api')
            ->deleteJson("/api/tenant/v1/product/products/{$this->productA->id}/images/999999");

        $response->assertNotFound();
    }

    public function test_delete_image_for_nonexistent_product_returns_404(): void
    {
        $response = $this->actingAs($this->tenantAdmin, 'tenant-api')
            ->deleteJson("/api/tenant/v1/product/products/999999/images/{$this->imageA1->id}");

        $response->assertNotFound();
    }
}
