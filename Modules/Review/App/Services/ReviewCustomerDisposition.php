<?php

declare(strict_types=1);

namespace Modules\Review\App\Services;

use Illuminate\Database\Eloquent\Model;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\Review\App\Contracts\ReviewCustomerDispositionInterface;
use Modules\Review\App\Contracts\ReviewRepositoryInterface;
use Modules\Review\App\Enums\ReviewStatus;
use Modules\Review\App\Jobs\PurgeReviewImage;
use Modules\Review\App\Models\Review;

final readonly class ReviewCustomerDisposition implements ReviewCustomerDispositionInterface
{
    public function __construct(
        private readonly ReviewRepositoryInterface $reviews,
        private AuditLogServiceInterface $audit) {}

    public function erase(int $customerId, Model $actor): void
    {
        $this->reviews->lockReviews($customerId)->each(fn (Review $review) => $this->withdraw($review, $actor));
        $this->reviews->removeVotesBy($customerId);
        $this->reviews->disposeQuestions($customerId);
    }

    public function merge(int $sourceId, int $survivorId, Model $actor): void
    {
        $byProduct = $this->reviews->lockReviews($sourceId, $survivorId)
            ->groupBy(fn (Review $review): string => $review->tenant_id.':'.$review->product_id);

        foreach ($byProduct as $reviews) {
            $source = $reviews->first(fn (Review $review): bool => (int) $review->user_id === $sourceId);
            if (! $source) {
                continue;
            }
            $survivor = $reviews->first(fn (Review $review): bool => (int) $review->user_id === $survivorId);
            abort_if($source->status === ReviewStatus::HIDDEN || $survivor?->status === ReviewStatus::HIDDEN, 409);
            if ($survivor) {
                abort_if($source->status === ReviewStatus::PENDING || $survivor->status === ReviewStatus::PENDING, 409);
                if ($this->publishedAndVerified($survivor) || ! $this->publishedAndVerified($source)) {
                    $this->withdraw($source, $actor);

                    continue;
                }

                $this->withdraw($survivor, $actor);
            }
            $this->reviews->transferReview($source, $survivorId);
            $this->reviews->removeVotesBy($survivorId, (int) $source->id);
            $this->audit->recordTransactional((int) $source->tenant_id, 'review.customer_merged', $source, [], $actor);
        }
        $this->reviews->removeVotesBy($sourceId);
        $this->reviews->disposeQuestions($sourceId, $survivorId);
    }

    private function publishedAndVerified(Review $review): bool
    {
        return $review->status === ReviewStatus::APPROVED && (bool) $review->is_verified_purchase;
    }

    private function withdraw(Review $review, Model $actor): void
    {
        $paths = $review->images->pluck('path');
        $this->audit->recordTransactional((int) $review->tenant_id, 'review.customer_disposition_withdrawn', $review, [], $actor);
        // The observer reconciles the tenant's product rating summary after deletion.
        $this->reviews->withdraw($review);
        foreach ($paths as $path) {
            PurgeReviewImage::dispatch($path)->onQueue('maintenance')->afterCommit();
        }
    }
}
