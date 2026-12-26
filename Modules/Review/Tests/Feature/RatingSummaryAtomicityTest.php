<?php

declare(strict_types=1);

namespace Modules\Review\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Admin\App\Models\Admin;
use Modules\AuditLog\App\Models\AuditLog;
use Modules\Product\App\Models\Product;
use Modules\Review\App\Contracts\ReviewModerationServiceInterface;
use Modules\Review\App\Contracts\ReviewReportServiceInterface;
use Modules\Review\App\Contracts\ReviewServiceInterface;
use Modules\Review\App\Enums\ReviewModerationAction;
use Modules\Review\App\Enums\ReviewReportReason;
use Modules\Review\App\Enums\ReviewStatus;
use Modules\Review\App\Enums\ReviewVoteType;
use Modules\Review\App\Models\Review;
use Modules\Review\App\Models\ReviewModerationEvent;
use Modules\Review\App\Models\ReviewReport;
use Modules\Review\App\Models\ReviewVote;
use Modules\Review\App\Repositories\ProductRatingSummaryRepository;
use Modules\Review\App\Services\ReviewCustomerDisposition;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Models\User;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\Tenancy\ActsWithinTenantContext;
use Tests\TestCase;

/**
 * REQ-071-003 — `ProductRatingSummary` never drifts from its own approved
 * reviews. Approving/rejecting recompute the summary atomically. US3.
 */
final class RatingSummaryAtomicityTest extends TestCase
{
    use ActsWithinTenantContext;
    use RefreshDatabase;

    #[TestWith([Review::class])]
    #[TestWith([ReviewModerationEvent::class])]
    public function test_review_decision_requires_both_revision_and_history(string $model): void
    {
        $tenant = $this->tenantInContext();
        $review = Review::factory()->create([
            'tenant_id' => $tenant->id, 'product_id' => Product::factory()->create(['tenant_id' => $tenant->id])->id,
            'user_id' => User::factory()->create()->id, 'status' => ReviewStatus::PENDING, 'rating' => 4,
        ]);
        $model::saving(static fn () => false);
        try {
            app(ReviewModerationServiceInterface::class)->approve($review, $review->revision);
            self::fail('A refused decision write must not be reported as approved.');
        } catch (\RuntimeException $error) {
            self::assertStringContainsString(class_basename($model), $error->getMessage());
        }

        self::assertSame(ReviewStatus::PENDING, $review->fresh()->status);
        self::assertSame($review->revision, $review->fresh()->revision);
        self::assertFalse($review->moderationHistory()->exists());
        self::assertNull(app(ProductRatingSummaryRepository::class)->findForProduct($tenant->id, $review->product_id));
    }

    public function test_rejected_report_resolution_does_not_record_a_resolution_audit(): void
    {
        $tenant = $this->tenantInContext();
        $review = Review::factory()->create([
            'tenant_id' => $tenant->id, 'product_id' => Product::factory()->create(['tenant_id' => $tenant->id])->id,
            'user_id' => User::factory()->create()->id, 'status' => ReviewStatus::APPROVED,
        ]);
        $reports = app(ReviewReportServiceInterface::class);
        $reports->report($review, User::factory()->create()->id, ReviewReportReason::Spam);
        $report = ReviewReport::sole();
        $actor = TenantAdmin::factory()->create(['tenant_id' => $tenant->id]);
        ReviewReport::updating(static fn () => false);
        try {
            $reports->resolve($tenant->id, $report->id, $actor);
            self::fail('A rejected report update must leave the report open.');
        } catch (\RuntimeException $error) {
            self::assertSame('ReviewReport resolution was rejected.', $error->getMessage());
        }
        self::assertNull($report->fresh()->resolved_at);
        self::assertFalse(AuditLog::query()->where('event', 'review_report.resolved')->exists());
    }

    public function test_rejected_helpful_vote_does_not_update_the_count(): void
    {
        $tenant = $this->tenantInContext();
        $review = Review::factory()->create([
            'tenant_id' => $tenant->id, 'product_id' => Product::factory()->create(['tenant_id' => $tenant->id])->id,
            'user_id' => User::factory()->create()->id, 'status' => ReviewStatus::APPROVED, 'helpful_count' => 0,
        ]);
        $voter = User::factory()->create(['tenant_id' => $tenant->id]);
        ReviewVote::creating(static fn () => false);
        try {
            app(ReviewServiceInterface::class)->vote($review, $voter, ReviewVoteType::HELPFUL);
            self::fail('The vote must be stored before it is counted.');
        } catch (\RuntimeException $error) {
            self::assertStringContainsString('ReviewVote', $error->getMessage());
        }
        self::assertSame(0, $review->fresh()->helpful_count);
        self::assertFalse($review->votes()->exists());
    }

    public function test_summary_reflects_only_approved_reviews_and_decrements_on_rejection(): void
    {
        $tenant = $this->tenantInContext();
        $productId = (int) Product::factory()->create(['tenant_id' => $tenant->id])->id;

        // Two pending reviews: a 5-star and a 3-star.
        $five = Review::factory()->create([
            'tenant_id' => $tenant->id, 'product_id' => $productId,
            'user_id' => User::factory()->create(['tenant_id' => $tenant->id])->id, 'rating' => 5,
            'status' => ReviewStatus::PENDING->value, 'is_verified_purchase' => 1, 'helpful_count' => 0,
        ]);
        $three = Review::factory()->create([
            'tenant_id' => $tenant->id, 'product_id' => $productId,
            'user_id' => User::factory()->create(['tenant_id' => $tenant->id])->id, 'rating' => 3,
            'status' => ReviewStatus::PENDING->value, 'is_verified_purchase' => 1, 'helpful_count' => 0,
        ]);

        $summaryRepo = app(ProductRatingSummaryRepository::class);
        $moderation = app(ReviewModerationServiceInterface::class);

        // No approved reviews yet → empty summary.
        $summary = $summaryRepo->findForProduct((int) $tenant->id, $productId);
        $this->assertNull($summary);

        // Approve the 5-star: avg = 5.00, count = 1.
        $five = $moderation->approve($five, $five->revision);
        $summary = $summaryRepo->findForProduct((int) $tenant->id, $productId);
        $this->assertSame(1, (int) $summary->review_count);
        // One 5-star review — `rating_5_count` is a histogram bucket, not the
        // star value.
        $this->assertSame(1, (int) $summary->rating_5_count);
        $this->assertSame('5.00', (string) $summary->avg_rating);

        // Approve the 3-star: avg = 4.00, count = 2.
        $moderation->approve($three, $three->revision);
        $summary = $summaryRepo->findForProduct((int) $tenant->id, $productId);
        $this->assertSame(2, (int) $summary->review_count);
        $this->assertSame(1, (int) $summary->rating_3_count);
        $this->assertSame('4.00', (string) $summary->avg_rating);

        // Reject the previously-approved 5-star: avg drops to 3.00, count = 1.
        $moderation->reject($five, 'off-topic', $five->revision);
        $summary = $summaryRepo->findForProduct((int) $tenant->id, $productId);
        $this->assertSame(1, (int) $summary->review_count);
        $this->assertSame(0, (int) $summary->rating_5_count);
        $this->assertSame('3.00', (string) $summary->avg_rating);
    }

    public function test_summary_is_exactly_recomputable_from_approved_reviews(): void
    {
        $tenant = Tenant::factory()->create();
        $productId = (int) Product::factory()->create(['tenant_id' => $tenant->id])->id;

        foreach (range(1, 5) as $i) {
            Review::factory()->create([
                'tenant_id' => $tenant->id, 'product_id' => $productId,
                'user_id' => User::factory()->create(['tenant_id' => $tenant->id])->id, 'rating' => $i,
                'status' => ReviewStatus::APPROVED->value, 'is_verified_purchase' => 1, 'helpful_count' => 0,
            ]);
        }

        $summary = app(ProductRatingSummaryRepository::class)->recompute((int) $tenant->id, $productId);

        // One of each rating 1-5 → avg = 3.00, count = 5.
        $this->assertSame(5, (int) $summary->review_count);
        $this->assertSame('3.00', (string) $summary->avg_rating);
        foreach (range(1, 5) as $star) {
            $this->assertSame(1, (int) $summary->{"rating_{$star}_count"});
        }
    }

    public function test_platform_hold_requires_a_fresh_reasoned_decision_and_restore_returns_the_review_to_pending(): void
    {
        $tenant = Tenant::factory()->create();
        $buyer = User::factory()->create(['tenant_id' => $tenant->id]);
        $product = Product::factory()->create(['tenant_id' => $tenant->id]);
        $review = Review::factory()->create([
            'tenant_id' => $tenant->id,
            'product_id' => $product->id,
            'user_id' => $buyer->id,
            'rating' => 4,
            'status' => ReviewStatus::APPROVED,
        ]);
        $admin = Admin::factory()->superAdmin()->create();
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => TenantRole::PERMISSION_TYPE_ALL]);
        $moderator = TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id]);
        $platformRoute = "/api/admin/v1/reviews/{$review->id}";
        $tenantApproveRoute = "/api/tenant/v1/reviews/{$review->id}/approve";
        $authorRoute = "/api/user/v1/products/{$product->id}/reviews/{$review->id}";

        $this->actingAs($admin, 'admin-api');
        $this->deleteJson($platformRoute)->assertUnprocessable()->assertJsonValidationErrors(['expected_revision', 'reason']);
        $this->deleteJson($platformRoute, ['expected_revision' => 1, 'reason' => 'Investigate a policy report'])
            ->assertOk()->assertJsonPath('data.status', ReviewStatus::HIDDEN->value)->assertJsonPath('data.revision', 2);
        $this->postJson("{$platformRoute}/restore", ['expected_revision' => 1, 'reason' => 'Clear the hold'])
            ->assertConflict()->assertJsonPath('errors.0', 'stale_revision');

        $this->app['auth']->forgetGuards();
        $this->actingAs($moderator, 'tenant-api');
        $this->putJson($tenantApproveRoute)->assertUnprocessable()->assertJsonValidationErrors('expected_revision');
        $this->putJson($tenantApproveRoute, ['expected_revision' => 2])->assertConflict()->assertJsonPath('errors.0', 'invalid_transition');

        $this->app['auth']->forgetGuards();
        $this->actingAs($buyer, 'user-api')->withHeader('X-Tenant-ID', (string) $tenant->id);
        $this->putJson($authorRoute, ['title' => 'First attempt'])->assertConflict()->assertJsonPath('errors.0', 'platform_hold');

        $this->app['auth']->forgetGuards();
        $this->flushHeaders()->actingAs($admin, 'admin-api');
        $this->postJson("{$platformRoute}/restore", ['expected_revision' => 2, 'reason' => 'Clear the hold'])
            ->assertOk()->assertJsonPath('data.status', ReviewStatus::PENDING->value)->assertJsonPath('data.revision', 3);
        $this->assertDatabaseHas('review_moderation_events', [
            'tenant_id' => $tenant->id,
            'review_id' => $review->id,
            'action' => ReviewModerationAction::PlatformRestore->value,
            'actor_id' => $admin->id,
            'previous_status' => ReviewStatus::HIDDEN->value,
            'status' => ReviewStatus::PENDING->value,
            'reason' => 'Clear the hold',
            'revision' => 3,
        ]);

        $this->app['auth']->forgetGuards();
        $this->actingAs($moderator, 'tenant-api');
        $this->putJson($tenantApproveRoute, ['expected_revision' => 3])->assertOk()->assertJsonPath('data.revision', 4);

        $this->app['auth']->forgetGuards();
        $this->actingAs($buyer, 'user-api')->withHeader('X-Tenant-ID', (string) $tenant->id);
        $this->putJson($authorRoute, ['expected_revision' => 4, 'rating' => 2])
            ->assertOk()->assertJsonPath('data.status', ReviewStatus::PENDING->value)->assertJsonPath('data.revision', 5);
        $summary = app(ProductRatingSummaryRepository::class)->findForProduct((int) $tenant->id, (int) $product->id);
        $this->assertSame(0, (int) $summary?->review_count);
    }

    public function test_customer_vote_erasure_recounts_all_affected_products_in_one_aggregate(): void
    {
        $voter = User::factory()->create();
        $other = User::factory()->create();
        $ids = [];
        foreach ([0, 1, 2] as $index) {
            $tenant = Tenant::factory()->create();
            $review = Review::factory()->create([
                'tenant_id' => $tenant->id,
                'product_id' => Product::factory()->create(['tenant_id' => $tenant->id])->id,
                'user_id' => User::factory()->create()->id, 'rating' => 4,
                'status' => ReviewStatus::PENDING, 'helpful_count' => $index === 0 ? 2 : 1,
            ]);
            $review->votes()->create(['user_id' => $voter->id, 'vote' => ReviewVoteType::HELPFUL]);
            if ($index === 0) {
                $review->votes()->create(['user_id' => $other->id, 'vote' => ReviewVoteType::HELPFUL]);
            }
            $ids[] = $review->id;
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        DB::transaction(fn () => app(ReviewCustomerDisposition::class)->erase($voter->id, $voter));
        $aggregates = collect(DB::getQueryLog())->pluck('query')->filter(
            fn (string $sql) => str_contains($sql, 'review_votes') && str_contains(strtolower($sql), 'count(')
        );
        DB::disableQueryLog();
        self::assertSame([1, 0, 0], Review::whereIn('id', $ids)->orderBy('id')->pluck('helpful_count')->all());
        self::assertCount(1, $aggregates);
    }

    public function test_a_refused_withdrawal_rolls_back_the_disposition_audit(): void
    {
        $tenant = Tenant::factory()->create();
        $customer = User::factory()->create();
        $review = Review::factory()->create([
            'tenant_id' => $tenant->id, 'product_id' => Product::factory()->create(['tenant_id' => $tenant->id])->id,
            'user_id' => $customer->id, 'rating' => 5, 'status' => ReviewStatus::PENDING,
        ]);
        Review::deleting(static fn () => false);

        try {
            DB::transaction(fn () => app(ReviewCustomerDisposition::class)->erase($customer->id, $customer));
            self::fail('Withdrawal must abort when the review was retained.');
        } catch (\RuntimeException $e) {
            self::assertSame('Review withdrawal was rejected.', $e->getMessage());
        }
        self::assertNotNull($review->fresh());
        self::assertFalse(AuditLog::query()->where('event', 'review.customer_disposition_withdrawn')->exists());
    }
}
