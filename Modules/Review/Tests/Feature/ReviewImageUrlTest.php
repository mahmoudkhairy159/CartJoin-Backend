<?php

declare(strict_types=1);

namespace Modules\Review\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Admin\App\Models\Admin;
use Modules\Core\App\Services\ResponsiveImageService;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Review\App\Contracts\ReviewModerationServiceInterface;
use Modules\Review\App\Enums\ReviewMediaStatus;
use Modules\Review\App\Enums\ReviewStatus;
use Modules\Review\App\Jobs\GenerateReviewImageVariants;
use Modules\Review\App\Jobs\PurgeReviewImage;
use Modules\Review\App\Models\Review;
use Modules\Review\App\Models\ReviewImage;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Tests\TestCase;

class ReviewImageUrlTest extends TestCase
{
    use RefreshDatabase;

    public function test_upload_only_exposes_approved_display_variants_for_a_visible_product(): void
    {
        if (! function_exists('imagewebp')) {
            $this->markTestSkipped('GD WebP is unavailable.');
        }

        $disk = Storage::fake('s3');
        $disk->buildTemporaryUrlsUsing(fn (string $path): string => 'https://media.example.test/'.$path.'?signed=1');
        $privateUploads = \Mockery::mock($disk);
        $privateUploads->shouldReceive('putFileAs')->once()
            ->with(\Mockery::type('string'), \Mockery::type(UploadedFile::class), \Mockery::type('string'), ['visibility' => 'private'])
            ->andReturnUsing($disk->putFileAs(...));
        Storage::set('s3', $privateUploads);
        Queue::fake([GenerateReviewImageVariants::class, PurgeReviewImage::class]);

        $tenant = Tenant::factory()->create();
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->tenantCustomers()->firstOrCreate(['tenant_id' => $tenant->id]);
        $product = Product::factory()->create([
            'tenant_id' => $tenant->id,
            'status' => ProductStatus::ACTIVE,
            'published_at' => now()->subMinute(),
        ]);
        ProductVariant::factory()->create(['tenant_id' => $tenant->id, 'product_id' => $product->id, 'price' => '10.00', 'is_active' => 1]);
        $review = Review::factory()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'product_id' => $product->id,
            'status' => ReviewStatus::APPROVED,
        ]);

        $this->actingAs($user, 'user-api')->withHeader('X-Tenant-ID', (string) $tenant->id);
        $reviews = "/api/user/v1/products/{$product->id}/reviews";
        $upload = $this->postJson("{$reviews}/{$review->id}/images", [
            'image' => UploadedFile::fake()->image('photo.jpg', 800, 600),
        ])->assertCreated()
            ->assertJsonPath('data.media_status', 'processing')
            ->assertJsonPath('data.url', null)
            ->assertJsonMissingPath('data.path');
        $image = ReviewImage::query()->findOrFail($upload->json('data.id'));
        $disk->assertExists($image->path);
        $this->assertSame(ReviewStatus::PENDING, $review->refresh()->status);

        (new GenerateReviewImageVariants((int) $tenant->id, (int) $image->id, $image->path))
            ->handle(app(ResponsiveImageService::class));
        $this->assertSame(ReviewMediaStatus::Ready, $image->refresh()->media_status);
        $variantPath = $image->image_variants[0]['path'];
        $url = 'https://media.example.test/'.$variantPath.'?signed=1';
        $this->assertSame('image/webp', getimagesizefromstring($disk->get($variantPath))['mime']);

        $review->images()->create(['path' => 'https://legacy.example.test/review.jpg', 'sort_order' => 1]);

        $this->app['auth']->forgetGuards();
        $this->getJson($reviews)
            ->assertOk()
            ->assertJsonCount(0, 'data.data');

        $review->refresh();
        app(ReviewModerationServiceInterface::class)->approve($review, $review->revision);
        $this->assertSame(ReviewMediaStatus::Approved, $image->refresh()->media_status);

        $this->getJson($reviews)
            ->assertOk()
            ->assertJsonMissingPath('data.data.0.user_id')
            ->assertJsonMissingPath('data.data.0.images.0.path')
            ->assertJsonPath('data.data.0.images.0.url', $url)
            ->assertJsonCount(1, 'data.data.0.images');

        $product->forceFill(['published_at' => null])->save();
        $this->getJson($reviews)->assertNotFound();
        $this->getJson("{$reviews}/summary")->assertNotFound();

        $this->flushHeaders()
            ->actingAs(Admin::factory()->superAdmin()->create(), 'admin-api')
            ->getJson("/api/admin/v1/reviews/{$review->id}")
            ->assertOk()
            ->assertJsonPath('data.images.0.url', $url)
            ->assertJsonPath('data.images.1.url', null);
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
