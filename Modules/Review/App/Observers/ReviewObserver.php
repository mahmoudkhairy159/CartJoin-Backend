<?php

declare(strict_types=1);

namespace Modules\Review\App\Observers;

use Illuminate\Support\Facades\DB;
use Modules\Review\App\Enums\ReviewStatus;
use Modules\Review\App\Events\ReviewPublished;
use Modules\Review\App\Models\Review;
use Modules\Review\App\Repositories\ProductRatingSummaryRepository;
use Modules\Webhook\App\Contracts\WebhookPublicationInterface;

/**
 * Keeps `product_rating_summaries` reconciled with the approved-review ground
 * truth (REQ-071-003) and fires `ReviewPublished` on every to-`approved`
 * transition. Registered in `ReviewServiceProvider::boot()` (T013).
 */
final class ReviewObserver
{
    public function __construct(
        private readonly ProductRatingSummaryRepository $summaryRepository,
    ) {}

    public function created(Review $review): void
    {
        if ($review->status === ReviewStatus::APPROVED) {
            $this->summaryRepository->recompute((int) $review->tenant_id, (int) $review->product_id);
            $published = clone $review;
            app(WebhookPublicationInterface::class)->publishAfterCommit(new ReviewPublished($published));
        }
    }

    public function updated(Review $review): void
    {
        $statusChanged = $review->wasChanged('status');
        $ratingChanged = $review->wasChanged('rating');

        // Recompute on any transition across the approved boundary, and also
        // when an already-approved review's rating is edited (the
        // distribution shifts without a status change).
        $crossesApprovedBoundary = $statusChanged && (
            $review->getOriginal('status') === ReviewStatus::APPROVED
            || $review->status === ReviewStatus::APPROVED
        );

        if ($crossesApprovedBoundary || ($ratingChanged && $review->status === ReviewStatus::APPROVED)) {
            $this->summaryRepository->recompute((int) $review->tenant_id, (int) $review->product_id);
        }

        if ($statusChanged && $review->status === ReviewStatus::APPROVED) {
            $published = clone $review;
            app(WebhookPublicationInterface::class)->publishAfterCommit(new ReviewPublished($published));
        }
    }

    public function deleted(Review $review): void
    {
        // A deleted approved review must leave the summary reconciled. The
        // service's delete() also recompute()s, but this covers any raw
        // model deletion path (e.g. tests) for safety.
        if ($review->status === ReviewStatus::APPROVED) {
            $this->summaryRepository->recompute((int) $review->tenant_id, (int) $review->product_id);
        }
    }
}
