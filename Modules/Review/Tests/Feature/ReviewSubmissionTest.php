<?php

declare(strict_types=1);

namespace Modules\Review\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Core\App\Services\ResponsiveImageService;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Product\App\Models\Product;
use Modules\Review\App\Contracts\ReviewModerationServiceInterface;
use Modules\Review\App\Contracts\ReviewServiceInterface;
use Modules\Review\App\Enums\ReviewMediaStatus;
use Modules\Review\App\Enums\ReviewStatus;
use Modules\Review\App\Exceptions\ReviewValidationException;
use Modules\Review\App\Http\Resources\User\Review\PublicReviewImageResource;
use Modules\Review\App\Jobs\GenerateReviewImageVariants;
use Modules\Review\App\Jobs\PurgeReviewImage;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantSetting;
use Modules\User\App\Models\User;
use Tests\TestCase;

/**
 * REQ-071-001 — verified-purchase enforcement + uniqueness, and REQ-071-002
 * (tenant-configurable moderation). US1 + US2.
 *
 * These tests hit the service layer directly: the domain rules (verified-
 * purchase lookup, uniqueness, moderation mode) live there, and asserting
 * them at that layer keeps the tests independent of HTTP/auth wiring and
 * focused on the rules the spec calls out.
 */
final class ReviewSubmissionTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(Tenant $tenant): User
    {
        $user = User::create([
            'username' => 'user-'.Str::random(10),
            'tenant_id' => $tenant->id,
            'password' => bcrypt('secret'),
        ]);
        $user->tenantCustomers()->firstOrCreate(['tenant_id' => $tenant->id]);

        return $user;
    }

    private function seedDeliveredLine(Tenant $tenant, User $user, Product $product, string $status = OrderStatus::DELIVERED->value): OrderItem
    {
        $order = Order::factory()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'status' => $status,
            'payment_status' => 'paid',
            'shipping_status' => 'pending',
            'currency_id' => 1,
            'order_number' => 'ORD-'.Str::random(10),
            'subtotal' => 100,
            // `orders` has no `total` column — the money column is
            // `grand_total`, with `payable_total` beside it.
            'grand_total' => 100,
            'payable_total' => 100,
        ]);

        return OrderItem::create([
            'order_id' => $order->id,
            'tenant_id' => $tenant->id,
            'product_id' => $product->id,
            'product_name' => 'Test Product',
            'quantity' => 1,
            'unit_price' => 100,
            'line_total' => 100,
        ]);
    }

    public function test_submit_succeeds_for_a_real_delivered_order_line_and_marks_verified(): void
    {
        $tenant = Tenant::factory()->create();
        $user = $this->createUser($tenant);
        $product = Product::factory()->create(['tenant_id' => $tenant->id]);
        $line = $this->seedDeliveredLine($tenant, $user, $product);
        $service = app(ReviewServiceInterface::class);

        $review = $service->submit(
            ['order_item_id' => $line->id, 'product_id' => $product->id, 'rating' => 5, 'title' => 'Great'],
            $user,
            (int) $tenant->id,
        );

        $this->assertSame(ReviewStatus::PENDING, $review->status);
        $this->assertTrue((bool) $review->is_verified_purchase); // never fabricated
        $this->assertSame((int) $line->id, (int) $review->order_item_id);
    }

    public function test_public_review_photo_filter_paginates_matches_and_serves_generated_variants(): void
    {
        if (! function_exists('imagewebp')) {
            $this->markTestSkipped('GD WebP is unavailable.');
        }
        Queue::fake([GenerateReviewImageVariants::class, PurgeReviewImage::class]);
        $disk = Storage::fake('s3');
        $disk->buildTemporaryUrlsUsing(fn (string $path): string => 'https://review-images.example.test/'.$path);
        $tenant = Tenant::factory()->create();
        $user = $this->createUser($tenant);
        $product = Product::factory()->create(['tenant_id' => $tenant->id]);
        $service = app(ReviewServiceInterface::class);

        $line = $this->seedDeliveredLine($tenant, $user, $product);
        $review = $service->submit(
            ['order_item_id' => $line->id, 'product_id' => $product->id, 'rating' => 3],
            $user,
            (int) $tenant->id,
        );
        $review->update(['status' => ReviewStatus::APPROVED]);

        $otherUser = $this->createUser($tenant);
        $otherLine = $this->seedDeliveredLine($tenant, $otherUser, $product);
        $other = $service->submit(
            ['order_item_id' => $otherLine->id, 'product_id' => $product->id, 'rating' => 5],
            $otherUser,
            (int) $tenant->id,
        );
        $other->update(['status' => ReviewStatus::APPROVED]);

        $image = $service->uploadImage($review, UploadedFile::fake()->image('review.png', 800, 600), $user);
        (new GenerateReviewImageVariants((int) $tenant->id, (int) $image->id, $image->path))
            ->handle(app(ResponsiveImageService::class));

        $this->assertSame(ReviewMediaStatus::Ready, $image->refresh()->media_status);
        $this->assertSame(ReviewStatus::PENDING, $review->refresh()->status);
        $this->assertSame(0, $service->listApprovedForProduct((int) $tenant->id, (int) $product->id, ['hasPhotos' => 1], 1)->total());
        app(ReviewModerationServiceInterface::class)->approve($review, $review->revision);

        $page = $service->listApprovedForProduct((int) $tenant->id, (int) $product->id, ['hasPhotos' => 1, 'maximumRating' => 3], 1);
        $this->assertSame(1, $page->total());
        $this->assertSame($review->id, $page->items()[0]->id);
        $media = (new PublicReviewImageResource($page->items()[0]->images->sole()))->resolve();
        $this->assertArrayNotHasKey('path', $media);
        $this->assertStringStartsWith('https://review-images.example.test/', $media['url']);
        $this->assertSame([320, 768, 800], array_column($media['variants'], 'width'));
        $this->assertStringEndsWith('.webp', $media['variants'][0]['url']);
    }

    public function test_submit_is_rejected_without_an_order_item_id(): void
    {
        $tenant = Tenant::factory()->create();
        $user = $this->createUser($tenant);
        $product = Product::factory()->create(['tenant_id' => $tenant->id]);

        $this->expectException(ReviewValidationException::class);

        app(ReviewServiceInterface::class)->submit(
            ['order_item_id' => null, 'product_id' => $product->id, 'rating' => 5],
            $user,
            (int) $tenant->id,
        );
    }

    public function test_submit_is_rejected_when_the_order_is_not_delivered(): void
    {
        $tenant = Tenant::factory()->create();
        $user = $this->createUser($tenant);
        $product = Product::factory()->create(['tenant_id' => $tenant->id]);
        $line = $this->seedDeliveredLine($tenant, $user, $product, OrderStatus::SHIPPED->value);

        $this->expectException(ReviewValidationException::class);

        app(ReviewServiceInterface::class)->submit(
            ['order_item_id' => $line->id, 'product_id' => $product->id, 'rating' => 4],
            $user,
            (int) $tenant->id,
        );
    }

    public function test_submit_is_rejected_when_the_line_belongs_to_another_user(): void
    {
        $tenant = Tenant::factory()->create();
        $owner = $this->createUser($tenant);
        $intruder = $this->createUser($tenant);
        $product = Product::factory()->create(['tenant_id' => $tenant->id]);
        $line = $this->seedDeliveredLine($tenant, $owner, $product);

        $this->expectException(ReviewValidationException::class);

        app(ReviewServiceInterface::class)->submit(
            ['order_item_id' => $line->id, 'product_id' => $product->id, 'rating' => 4],
            $intruder, // wrong user
            (int) $tenant->id,
        );
    }

    public function test_a_second_review_for_the_same_product_by_the_same_user_is_rejected(): void
    {
        $tenant = Tenant::factory()->create();
        $user = $this->createUser($tenant);
        $product = Product::factory()->create(['tenant_id' => $tenant->id]);
        $line = $this->seedDeliveredLine($tenant, $user, $product);
        $service = app(ReviewServiceInterface::class);

        $service->submit(['order_item_id' => $line->id, 'product_id' => $product->id, 'rating' => 5], $user, (int) $tenant->id);

        // A second delivered line for the same product — still one review per (tenant, product, user).
        $secondLine = $this->seedDeliveredLine($tenant, $user, $product);

        $this->expectException(ReviewValidationException::class);

        $service->submit(['order_item_id' => $secondLine->id, 'product_id' => $product->id, 'rating' => 3], $user, (int) $tenant->id);
    }

    public function test_review_auto_approve_true_publishes_immediately(): void
    {
        $tenant = Tenant::factory()->create();
        // A tenant is provisioned with its settings row already, and
        // `tenant_settings.tenant_id` is unique — creating a second one threw.
        TenantSetting::updateOrCreate(
            ['tenant_id' => $tenant->id],
            ['review_auto_approve' => 1],
        );
        $user = $this->createUser($tenant);
        $product = Product::factory()->create(['tenant_id' => $tenant->id]);
        $line = $this->seedDeliveredLine($tenant, $user, $product);

        $review = app(ReviewServiceInterface::class)->submit(
            ['order_item_id' => $line->id, 'product_id' => $product->id, 'rating' => 5],
            $user,
            (int) $tenant->id,
        );

        $this->assertSame(ReviewStatus::APPROVED, $review->status);
    }
}
