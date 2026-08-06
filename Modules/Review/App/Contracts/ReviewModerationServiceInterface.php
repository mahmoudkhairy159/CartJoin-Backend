<?php

declare(strict_types=1);

namespace Modules\Review\App\Contracts;

use Modules\Review\App\Models\ProductQuestion;
use Modules\Review\App\Models\Review;

interface ReviewModerationServiceInterface
{
    /**
     * Approve a pending review; the observer recomputes the product's rating
     * summary atomically (REQ-071-003).
     */
    public function approve(Review $review): Review;

    /** Reject a review with a recorded reason; decrements the summary if it was approved. */
    public function reject(Review $review, string $reason): Review;

    /** Platform-level takedown: hides the review from the storefront. */
    public function hide(Review $review): Review;

    /** Publish a pending question (REQ-071-005). */
    public function publishQuestion(ProductQuestion $question): ProductQuestion;

    /** Hide a published/pending question. */
    public function hideQuestion(ProductQuestion $question): ProductQuestion;
}
