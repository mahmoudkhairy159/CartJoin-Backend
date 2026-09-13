<?php

declare(strict_types=1);

namespace Modules\Review\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Tenancy\ActsWithinTenantContext;
use Modules\Review\App\Contracts\ReviewModerationServiceInterface;
use Modules\Review\App\Enums\ReviewStatus;
use Modules\Review\App\Models\Review;
use Modules\Review\App\Repositories\ProductRatingSummaryRepository;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

/**
 * REQ-071-003 — `ProductRatingSummary` never drifts from its own approved
 * reviews. Approving/rejecting recompute the summary atomically. US3.
 */
final class RatingSummaryAtomicityTest extends TestCase
{
    use ActsWithinTenantContext;
    use RefreshDatabase;

    public function test_summary_reflects_only_approved_reviews_and_decrements_on_rejection(): void
    {
        $tenant = $this->tenantInContext();
        $productId = 4242;

        // Two pending reviews: a 5-star and a 3-star.
        $five = Review::create([
            'tenant_id' => $tenant->id, 'product_id' => $productId, 'user_id' => 101, 'rating' => 5,
            'status' => ReviewStatus::PENDING->value, 'is_verified_purchase' => 1, 'helpful_count' => 0,
        ]);
        $three = Review::create([
            'tenant_id' => $tenant->id, 'product_id' => $productId, 'user_id' => 102, 'rating' => 3,
            'status' => ReviewStatus::PENDING->value, 'is_verified_purchase' => 1, 'helpful_count' => 0,
        ]);

        $summaryRepo = app(ProductRatingSummaryRepository::class);
        $moderation = app(ReviewModerationServiceInterface::class);

        // No approved reviews yet → empty summary.
        $summary = $summaryRepo->findForProduct((int) $tenant->id, $productId);
        $this->assertNull($summary);

        // Approve the 5-star: avg = 5.00, count = 1.
        $moderation->approve($five->fresh());
        $summary = $summaryRepo->findForProduct((int) $tenant->id, $productId);
        $this->assertSame(1, (int) $summary->review_count);
        // One 5-star review — `rating_5_count` is a histogram bucket, not the
        // star value.
        $this->assertSame(1, (int) $summary->rating_5_count);
        $this->assertSame('5.00', (string) $summary->avg_rating);

        // Approve the 3-star: avg = 4.00, count = 2.
        $moderation->approve($three->fresh());
        $summary = $summaryRepo->findForProduct((int) $tenant->id, $productId);
        $this->assertSame(2, (int) $summary->review_count);
        $this->assertSame(1, (int) $summary->rating_3_count);
        $this->assertSame('4.00', (string) $summary->avg_rating);

        // Reject the previously-approved 5-star: avg drops to 3.00, count = 1.
        $moderation->reject($five->fresh(), 'off-topic');
        $summary = $summaryRepo->findForProduct((int) $tenant->id, $productId);
        $this->assertSame(1, (int) $summary->review_count);
        $this->assertSame(0, (int) $summary->rating_5_count);
        $this->assertSame('3.00', (string) $summary->avg_rating);
    }

    public function test_summary_is_exactly_recomputable_from_approved_reviews(): void
    {
        $tenant = Tenant::factory()->create();
        $productId = 5050;

        foreach (range(1, 5) as $i) {
            Review::create([
                'tenant_id' => $tenant->id, 'product_id' => $productId, 'user_id' => 200 + $i, 'rating' => $i,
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
}
