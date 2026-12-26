<?php

declare(strict_types=1);

namespace Modules\Product\Tests\Feature;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Modules\Core\App\Services\ResponsiveImageService;
use Modules\Product\App\Contracts\ProductMediaServiceInterface;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Enums\ProductType;
use Modules\Product\App\Jobs\GenerateProductImageVariants;
use Modules\Product\App\Jobs\ImportSeedProductImage;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductImage;
use Modules\Product\App\Models\ProductTranslation;
use Modules\Product\App\Repositories\ProductImageRepository;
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

    public function test_upload_rejects_missing_files_with_validation_errors_for_owned_products(): void
    {
        $this->actingAs($this->tenantAdmin, 'tenant-api')
            ->postJson("/api/tenant/v1/product/products/{$this->productA->id}/images", ['alt_text' => str_repeat('a', 256)])
            ->assertUnprocessable()->assertJsonPath('success', false)->assertJsonPath('statusCode', 422)
            ->assertJsonValidationErrors(['file', 'alt_text']);
    }

    public function test_multipart_gallery_upload_stores_the_original_exactly_once(): void
    {
        $disk = Storage::disk('s3');
        $recording = \Mockery::mock($disk);
        $writes = [];
        $recording->shouldReceive('putFileAs')->andReturnUsing(
            static function (...$args) use ($disk, &$writes) {
                $path = $disk->putFileAs(...$args);
                $writes[] = $path;

                return $path;
            }
        );
        Storage::set('s3', $recording);
        $file = UploadedFile::fake()->image('front.jpg', 128, 128);
        $response = $this->actingAs($this->tenantAdmin, 'tenant-api')
            ->post("/api/tenant/v1/product/products/{$this->productA->id}/images",
                ['file' => $file, 'alt_text' => 'Front'], ['Accept' => 'application/json'])
            ->assertCreated();
        $image = ProductImage::query()->where('product_id', $this->productA->id)->findOrFail($response->json('data.id'));

        self::assertSame('Front', $image->alt_text);
        self::assertSame([$image->path], $writes, 'Repeated writes to the same hashed key count as separate uploads.');
        $disk->assertExists($image->path);
    }

    public function test_vetoed_multipart_gallery_insert_removes_the_upload_on_rollback(): void
    {
        ProductImage::creating(static fn (ProductImage $image): bool => $image->alt_text !== 'Veto this image');

        $this->actingAs($this->tenantAdmin, 'tenant-api')
            ->post("/api/tenant/v1/product/products/{$this->productA->id}/images",
                ['file' => UploadedFile::fake()->image('front.jpg', 128, 128), 'alt_text' => 'Veto this image'],
                ['Accept' => 'application/json'])
            ->assertStatus(500)->assertJsonPath('success', false);

        self::assertSame([], Storage::disk('s3')->allFiles());
        $this->assertDatabaseCount('product_images', 3);
    }

    public function test_gallery_accepts_supported_raster_formats_at_five_mib(): void
    {
        $url = "/api/tenant/v1/product/products/{$this->productA->id}/images";
        $this->actingAs($this->tenantAdmin, 'tenant-api');

        foreach (['jpg' => 'jpeg', 'png' => 'png', 'gif' => 'gif', 'bmp' => 'bmp', 'webp' => 'webp'] as $extension => $mime) {
            $file = UploadedFile::fake()->create("photo.$extension", 5120, "image/$mime");
            $this->postJson($url, ['file' => $file, 'alt_text' => 'Front'])
                ->assertCreated()->assertJsonStructure(['data' => ['id', 'url']]);
        }
    }

    public function test_gallery_rejects_svg_and_files_one_byte_over_five_mib_before_storage(): void
    {
        $url = "/api/tenant/v1/product/products/{$this->productA->id}/images";
        $oversized = UploadedFile::fake()->create('large.png', 5120, 'image/png');
        $oversized->sizeToReport++;
        $this->actingAs($this->tenantAdmin, 'tenant-api');

        foreach ([UploadedFile::fake()->create('photo.svg', 1, 'image/svg+xml'), $oversized] as $file) {
            $this->postJson($url, ['file' => $file])->assertUnprocessable()
                ->assertJsonPath('statusCode', 422)->assertJsonValidationErrors('file');
        }
        $this->assertSame([], Storage::disk('s3')->allFiles());
        $this->assertDatabaseCount('product_images', 3);
    }

    public function test_reorder_rejects_invalid_lists_with_validation_errors_for_owned_products(): void
    {
        $url = "/api/tenant/v1/product/products/{$this->productA->id}/images/reorder";
        $this->actingAs($this->tenantAdmin, 'tenant-api')
            ->putJson($url)->assertUnprocessable()->assertJsonPath('success', false)
            ->assertJsonPath('statusCode', 422)->assertJsonValidationErrors('ids');
        $this->putJson($url, ['ids' => [0, 'not-an-id']])
            ->assertUnprocessable()->assertJsonValidationErrors(['ids.0', 'ids.1']);
        $this->putJson($url, ['ids' => [$this->imageA1->id, $this->imageA1->id]])
            ->assertUnprocessable()->assertJsonValidationErrors(['ids.0', 'ids.1']);
        $this->assertSame(1, (int) $this->imageA1->fresh()->sort_order);
    }

    public function test_reorder_applies_the_supplied_order_only_to_the_route_product(): void
    {
        $this->actingAs($this->tenantAdmin, 'tenant-api')
            ->putJson("/api/tenant/v1/product/products/{$this->productA->id}/images/reorder", [
                'ids' => [(string) $this->imageA2->id, (string) $this->imageA1->id],
                'product_id' => $this->productB->id,
            ])->assertOk();
        $this->assertSame(0, (int) $this->imageA2->fresh()->sort_order);
        $this->assertSame(1, (int) $this->imageA1->fresh()->sort_order);
        $this->assertSame(1, (int) $this->imageB1->fresh()->sort_order);
    }

    public function test_image_writes_check_authentication_and_ownership_before_validation(): void
    {
        $other = Tenant::factory()->create();
        $foreign = Product::create([
            'tenant_id' => $other->id,
            'type' => ProductType::SIMPLE->value,
            'status' => ProductStatus::ACTIVE->value,
            'sku' => 'SKU-FOREIGN-IMG',
        ]);
        $url = "/api/tenant/v1/product/products/{$foreign->id}/images";
        $this->postJson($url)->assertUnauthorized();
        $role = TenantRole::create([
            'tenant_id' => $this->tenant->id,
            'permission_type' => TenantRole::PERMISSION_TYPE_CUSTOM,
            'permissions' => [],
        ]);
        $denied = TenantAdmin::factory()->create(['tenant_id' => $this->tenant->id, 'role_id' => $role->id]);
        $this->actingAs($denied, 'tenant-api')->postJson($url)->assertForbidden();
        $this->actingAs($this->tenantAdmin, 'tenant-api')
            ->postJson($url, ['tenant_id' => $other->id])->assertNotFound();
        $this->putJson($url.'/reorder', ['tenant_id' => $other->id])->assertNotFound();
    }

    public function test_import_requires_an_uploaded_spreadsheet(): void
    {
        $this->actingAs($this->tenantAdmin, 'tenant-api')
            ->postJson('/api/tenant/v1/product/products/import')
            ->assertUnprocessable()->assertJsonValidationErrors('file');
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

    public function test_vetoed_primary_delete_cannot_schedule_file_removal_or_change_the_primary(): void
    {
        ProductImage::deleting(fn (ProductImage $image): bool => $image->id !== $this->imageA1->id);
        $this->actingAs($this->tenantAdmin, 'tenant-api')
            ->deleteJson("/api/tenant/v1/product/products/{$this->productA->id}/images/{$this->imageA1->id}")
            ->assertStatus(500)->assertJsonPath('success', false);
        $this->assertDatabaseHas('product_images', ['id' => $this->imageA1->id, 'is_primary' => 1]);
        $this->assertDatabaseHas('product_images', ['id' => $this->imageA2->id, 'is_primary' => 0]);
    }

    public function test_primary_promotion_cannot_use_an_image_from_another_product(): void
    {
        $repository = app(ProductImageRepository::class);
        try {
            $repository->markPrimary($this->imageA2->id, $this->productB->id);
            self::fail('An image outside the parent was accepted.');
        } catch (ModelNotFoundException) {
            $this->assertDatabaseHas('product_images', ['id' => $this->imageB1->id, 'is_primary' => 1]);
            $this->assertDatabaseHas('product_images', ['id' => $this->imageA2->id, 'is_primary' => 0]);
        }
    }

    public function test_reordering_one_gallery_batches_position_updates(): void
    {
        $repository = app(ProductImageRepository::class);
        \DB::flushQueryLog();
        \DB::enableQueryLog();
        try {
            $repository->reorder($this->productA->id, [$this->imageA2->id, $this->imageA1->id]);
            $updates = array_filter(\DB::getQueryLog(), static fn (array $entry): bool => str_starts_with(strtolower($entry['query']), 'update') && str_contains($entry['query'], 'product_images'));
        } finally {
            \DB::disableQueryLog();
            \DB::flushQueryLog();
        }
        self::assertSame(0, $this->imageA2->fresh()->sort_order);
        self::assertSame(1, $this->imageA1->fresh()->sort_order);
        self::assertCount(1, $updates);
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

    public function test_delete_does_not_classify_unrelated_service_failures_as_missing_images(): void
    {
        $service = $this->mock(ProductMediaServiceInterface::class);
        $service->expects('ownsProduct')->andReturnTrue();
        $service->expects('delete')->andThrow(new \RuntimeException('Storage service not found'));

        $this->actingAs($this->tenantAdmin, 'tenant-api')
            ->deleteJson("/api/tenant/v1/product/products/{$this->productA->id}/images/{$this->imageA2->id}")
            ->assertStatus(500)
            ->assertDontSee('Storage service not found')
            ->assertJsonPath('statusCode', 500);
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

        // Validation and ownership failures must never depend on translated exception text.
        foreach ([$otherImage->id, $this->imageB1->id, 999999] as $imageId) {
            $this->deleteJson("/api/tenant/v1/product/products/{$this->productA->id}/images/$imageId", [], [
                'Accept-Language' => 'ar',
            ])->assertNotFound()->assertExactJson([
                'success' => false,
                'statusCode' => 404,
                'message' => __('product::app.products.not-found', [], 'ar'),
            ]);
        }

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
