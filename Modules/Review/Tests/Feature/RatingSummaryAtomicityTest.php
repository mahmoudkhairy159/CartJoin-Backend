<?php

declare(strict_types=1);

namespace Modules\Review\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Product\App\Models\Product;
use Modules\Review\App\Contracts\ReviewModerationServiceInterface;
use Modules\Review\App\Enums\ReviewModerationAction;
use Modules\Review\App\Enums\ReviewStatus;
use Modules\Review\App\Models\Review;
use Modules\Review\App\Repositories\ProductRatingSummaryRepository;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Models\User;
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
}
