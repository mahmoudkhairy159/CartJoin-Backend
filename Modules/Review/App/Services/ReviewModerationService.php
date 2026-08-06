<?php

declare(strict_types=1);

namespace Modules\Review\App\Services;

use Illuminate\Support\Facades\DB;
use Modules\Review\App\Contracts\ReviewModerationServiceInterface;
use Modules\Review\App\Enums\ProductQuestionStatus;
use Modules\Review\App\Enums\ReviewStatus;
use Modules\Review\App\Events\ReviewModerated;
use Modules\Review\App\Models\ProductQuestion;
use Modules\Review\App\Models\Review;
use Modules\Review\App\Repositories\ProductQuestionRepository;
use Modules\Review\App\Repositories\ProductRatingSummaryRepository;
use Modules\Review\App\Repositories\ReviewRepository;

/**
 * The moderation surface: the only authority that moves a review's `status`
 * after submission. Every to/from-`approved` transition recomputes the
 * product's rating summary atomically (REQ-071-003) via the observer, so the
 * summary can never drift from the approved-review ground truth.
 */
class ReviewModerationService implements ReviewModerationServiceInterface
{
    public function __construct(
        protected readonly ReviewRepository $reviewRepository,
        protected readonly ProductRatingSummaryRepository $summaryRepository,
        protected readonly ProductQuestionRepository $questionRepository,
    ) {}

    public function approve(Review $review): Review
    {
        return $this->transition($review, ReviewStatus::APPROVED, approved: true);
    }

    public function reject(Review $review, string $reason): Review
    {
        // Rejection never carries over to the public summary; if the review
        // was previously approved, the to/from-approved recomputation
        // decrements it correctly.
        return $this->transition($review, ReviewStatus::REJECTED, approved: false, reason: $reason);
    }

    public function hide(Review $review): Review
    {
        return $this->transition($review, ReviewStatus::HIDDEN, approved: false);
    }

    public function publishQuestion(ProductQuestion $question): ProductQuestion
    {
        return $this->questionRepository->update(
            ['status' => ProductQuestionStatus::PUBLISHED],
            (int) $question->id,
        );
    }

    public function hideQuestion(ProductQuestion $question): ProductQuestion
    {
        return $this->questionRepository->update(
            ['status' => ProductQuestionStatus::HIDDEN],
            (int) $question->id,
        );
    }

    /**
     * The single place a moderation `status` write happens. Updates the row,
     * recomputes the summary if the transition crosses the approved
     * boundary, and dispatches the moderation-outcome event after commit.
     */
    private function transition(Review $review, ReviewStatus $to, bool $approved, ?string $reason = null): Review
    {
        $from = $review->status;
        $crossesApprovedBoundary = $from === ReviewStatus::APPROVED || $to === ReviewStatus::APPROVED;

        return DB::transaction(function () use ($review, $to, $approved, $reason, $from, $crossesApprovedBoundary): Review {
            $payload = ['status' => $to];

            if ($reason !== null && $to === ReviewStatus::REJECTED) {
                // The schema has no rejection_reason column, so we keep the
                // reason in the dispatch payload + notification only; the
                // status itself records the rejection.
            }

            $updated = $this->reviewRepository->update($payload, (int) $review->id);

            // Recompute the summary only on the approved boundary — the one
            // transition that changes the distribution. Done inline (not in
            // an observer) so moderation and the observer share the same
            // transaction and a failure rolls both back.
            if ($crossesApprovedBoundary) {
                $this->summaryRepository->recompute((int) $review->tenant_id, (int) $review->product_id);
            }

            DB::afterCommit(fn () => ReviewModerated::dispatch($updated, $from, $to, $approved, $reason));

            return $updated;
        });
    }
}
