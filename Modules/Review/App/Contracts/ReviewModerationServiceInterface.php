<?php

declare(strict_types=1);

namespace Modules\Review\App\Contracts;

use Illuminate\Database\Eloquent\Model;
use Modules\Admin\App\Models\Admin;
use Modules\Review\App\Models\ProductQuestion;
use Modules\Review\App\Models\Review;

interface ReviewModerationServiceInterface
{
    /**
     * Approve a pending review; the observer recomputes the product's rating
     * summary atomically (REQ-071-003).
     */
    public function approve(Review $review, ?int $expectedRevision = null, ?Model $actor = null, ?string $reason = null): Review;

    /** Reject a review with a recorded reason; decrements the summary if it was approved. */
    public function reject(Review $review, string $reason, ?int $expectedRevision = null, ?Model $actor = null): Review;

    /** Platform-level takedown: hides the review from the storefront. */
    public function hide(Review $review, string $reason, int $expectedRevision, Admin $actor): Review;

    public function restore(Review $review, string $reason, int $expectedRevision, Admin $actor): Review;

    public function autoApprove(int $tenantId): bool;

    public function updateAutoApprove(int $tenantId, bool $autoApprove): void;

    public function inboxInvitationsEnabled(int $tenantId): bool;

    public function updateSettings(int $tenantId, bool $autoApprove, ?bool $inboxInvitations, Model $actor): void;

    /** Publish a pending question (REQ-071-005). */
    public function publishQuestion(ProductQuestion $question): ProductQuestion;

    /** Hide a published/pending question. */
    public function hideQuestion(ProductQuestion $question): ProductQuestion;
}
