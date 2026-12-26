<?php

declare(strict_types=1);

namespace Modules\Review\Tests\Feature;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Product\App\Models\Product;
use Modules\Review\App\Contracts\ReviewServiceInterface;
use Modules\Review\App\Enums\ProductQuestionStatus;
use Modules\Review\App\Enums\ReviewModerationAction;
use Modules\Review\App\Enums\ReviewStatus;
use Modules\Review\App\Http\Resources\User\Review\ReviewResource;
use Modules\Review\App\Models\ProductQuestion;
use Modules\Review\App\Models\Review;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

final class ReviewDetailReadTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_details_include_only_the_latest_fifty_own_revisions_and_vendor_details_exclude_them(): void
    {
        [$tenant, $vendor, $product, $user] = $this->actors();
        $other = Tenant::factory()->create();
        $review = Review::create([
            'tenant_id' => $tenant->id, 'product_id' => $product->id, 'user_id' => $user->id,
            'rating' => 4, 'status' => ReviewStatus::PENDING, 'is_verified_purchase' => true,
        ]);
        $events = [];
        foreach (range(1, 53) as $revision) {
            $events[] = [
                'tenant_id' => $revision === 53 ? $other->id : $tenant->id,
                'review_id' => $review->id, 'revision' => $revision,
                'action' => ReviewModerationAction::Approve->value,
            ];
        }
        DB::table('review_moderation_events')->insert($events);
        $service = app(ReviewServiceInterface::class);

        foreach ([$service->findGlobalDetail($review->id), $service->findTenantDetail($tenant->id, $review->id)] as $detail) {
            self::assertNotNull($detail);
            $response = (new ReviewResource($detail))->resolve();
            self::assertSame(range(52, 3), collect($response['moderation_history'])->pluck('revision')->all());
            self::assertArrayHasKey('images', $response);
            self::assertArrayHasKey('responses', $response);
            self::assertSame($user->name, $response['user_name']);
            self::assertTrue($detail->product->relationLoaded('translations'));
        }

        self::assertNull($service->findTenantDetail($other->id, $review->id));
        self::assertNull($service->findVendorDetail($vendor->id, $other->id, $review->id));
        self::assertNull($service->findVendorDetail($vendor->id + 1, $tenant->id, $review->id));
        $seller = $service->findVendorDetail($vendor->id, $tenant->id, $review->id);
        self::assertNotNull($seller);
        self::assertTrue($seller->relationLoaded('responses'));
        self::assertTrue($seller->relationLoaded('images'));
        self::assertFalse($seller->relationLoaded('moderationHistory'));
        self::assertFalse($seller->relationLoaded('user'));

        $decision = $service->tenantReviewDecision($tenant->id, $review);
        self::assertTrue($decision->relationLoaded('user'));
        self::assertTrue($decision->product->relationLoaded('translations'));
        self::assertFalse($decision->relationLoaded('moderationHistory'));
        $this->expectException(ModelNotFoundException::class);
        $service->tenantReviewDecision($other->id, $review);
    }

    public function test_questions_keep_answers_on_detail_only_and_deny_foreign_actor_and_product_scopes(): void
    {
        [$tenant, $vendor, $product, $user] = $this->actors();
        $other = Tenant::factory()->create();
        $question = ProductQuestion::create([
            'tenant_id' => $tenant->id, 'product_id' => $product->id, 'user_id' => $user->id,
            'question' => 'Is this available?', 'status' => ProductQuestionStatus::PENDING,
        ]);
        $service = app(ReviewServiceInterface::class);

        self::assertNull($service->findTenantQuestionDetail($other->id, $question->id));
        $detail = $service->findTenantQuestionDetail($tenant->id, $question->id);
        self::assertNotNull($detail);
        self::assertTrue($detail->relationLoaded('answers'));
        self::assertTrue($detail->relationLoaded('user'));
        $seller = $service->findQuestionForVendor($vendor->id, $tenant->id, $question->id);
        self::assertNotNull($seller);
        self::assertTrue($seller->relationLoaded('answers'));
        self::assertFalse($seller->relationLoaded('user'));
        self::assertNull($service->findQuestionForVendor($vendor->id + 1, $tenant->id, $question->id));
        $published = $service->tenantQuestionDecision($tenant->id, $question);
        self::assertTrue($published->relationLoaded('user'));
        self::assertFalse($published->relationLoaded('answers'));

        DB::table('product_questions')->where('id', $question->id)->update(['tenant_id' => $other->id]);
        self::assertNull($service->findQuestionForVendor($vendor->id, $other->id, $question->id));
        $this->expectException(ModelNotFoundException::class);
        $service->tenantQuestionDecision($other->id, $question);
    }

    private function actors(): array
    {
        $tenant = Tenant::factory()->create();
        $vendor = Vendor::factory()->create();
        $product = Product::factory()->create(['tenant_id' => $tenant->id, 'vendor_id' => $vendor->id]);
        $user = User::factory()->create(['tenant_id' => $tenant->id]);

        return [$tenant, $vendor, $product, $user];
    }
}
