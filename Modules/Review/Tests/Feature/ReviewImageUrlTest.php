<?php

declare(strict_types=1);

namespace Modules\Review\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Admin\App\Models\Admin;
use Modules\Core\App\Services\ResponsiveImageService;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\Product;
use Modules\Review\App\Enums\ReviewStatus;
use Modules\Review\App\Models\Review;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Tests\TestCase;

class ReviewImageUrlTest extends TestCase
{
    use RefreshDatabase;

    public function test_upload_and_review_listing_return_display_urls(): void
    {
        if (! function_exists('imagewebp')) {
            $this->markTestSkipped('GD WebP is unavailable.');
        }

        $disk = Storage::fake('s3');
        $disk->buildTemporaryUrlsUsing(fn (string $path): string => 'https://media.example.test/'.$path.'?signed=1');

        $tenant = Tenant::factory()->create();
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->tenantCustomers()->firstOrCreate(['tenant_id' => $tenant->id]);
        $product = Product::factory()->create(['tenant_id' => $tenant->id, 'status' => ProductStatus::ACTIVE]);
        $review = Review::factory()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'product_id' => $product->id,
            'status' => ReviewStatus::APPROVED,
        ]);

        $this->actingAs($user, 'user-api')->withHeader('X-Tenant-ID', (string) $tenant->id);
        $reviews = "/api/user/v1/products/{$product->id}/reviews";
        $upload = $this->postJson("{$reviews}/{$review->id}/images", [
            'image' => UploadedFile::fake()->image('photo.jpg'),
        ])->assertCreated();
        $path = $upload->json('data.path');
        $url = 'https://media.example.test/'.$path.'?signed=1';
        $disk->assertExists($path);
        $upload->assertJsonPath('data.url', $url);

        $this->assertNotEmpty(app(ResponsiveImageService::class)->generate('s3', $path, preserveOriginal: false));
        $this->assertSame('image/webp', getimagesizefromstring($disk->get($path))['mime']);

        $legacyUrl = 'https://legacy.example.test/review.jpg';
        $review->images()->create(['path' => $legacyUrl, 'sort_order' => 1]);

        $this->app['auth']->forgetGuards();
        $this->getJson($reviews)
            ->assertOk()
            ->assertJsonPath('data.data.0.images.0.path', $path)
            ->assertJsonPath('data.data.0.images.0.url', $url)
            ->assertJsonPath('data.data.0.images.1.url', $legacyUrl);

        $this->flushHeaders()
            ->actingAs(Admin::factory()->superAdmin()->create(), 'admin-api')
            ->getJson("/api/admin/v1/reviews/{$review->id}")
            ->assertOk()
            ->assertJsonPath('data.images.0.url', $url)
            ->assertJsonPath('data.images.1.url', $legacyUrl);
    }

    public function test_review_image_variants_migration_preserves_existing_photos(): void
    {
        $migration = require module_path('Review', 'Database/migrations/2026_11_21_190000_add_image_variants_to_review_images_table.php');
        $this->assertTrue(Schema::hasColumn('review_images', 'image_variants'));
        $migration->down();
        $this->assertFalse(Schema::hasColumn('review_images', 'image_variants'));

        $tenant = Tenant::factory()->create();
        $review = Review::factory()->create([
            'tenant_id' => $tenant->id,
            'user_id' => User::factory()->create(['tenant_id' => $tenant->id])->id,
            'product_id' => Product::factory()->create(['tenant_id' => $tenant->id])->id,
        ]);
        $image = $review->images()->create(['path' => 'review-images/legacy.jpg', 'sort_order' => 0]);

        $migration->up();
        $this->assertDatabaseHas('review_images', [
            'id' => $image->id,
            'path' => $image->path,
            'image_variants' => null,
        ]);

        $variants = [['width' => 320, 'path' => 'review-images/legacy.jpg.responsive-thumbnail.webp']];
        $image->forceFill(['image_variants' => $variants])->save();
        $migration->up();
        $this->assertSame($variants, $image->refresh()->image_variants);

        $migration->down();
        $this->assertFalse(Schema::hasColumn('review_images', 'image_variants'));
        $this->assertDatabaseHas('review_images', ['id' => $image->id, 'path' => $image->path]);
    }
}
