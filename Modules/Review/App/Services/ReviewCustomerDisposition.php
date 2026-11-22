<?php

declare(strict_types=1);

namespace Modules\Review\App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\Review\App\Contracts\ReviewCustomerDispositionInterface;
use Modules\Review\App\Enums\ReviewStatus;
use Modules\Review\App\Enums\ReviewVoteType;
use Modules\Review\App\Jobs\PurgeReviewImage;
use Modules\Review\App\Models\Review;

final readonly class ReviewCustomerDisposition implements ReviewCustomerDispositionInterface
{
    public function __construct(private AuditLogServiceInterface $audit) {}

    public function erase(int $customerId, Model $actor): void
    {
        $this->lockReviews($customerId)->each(fn (Review $review) => $this->withdraw($review, $actor));
        $this->removeVotesBy($customerId);
        DB::table('product_questions')->where('user_id', $customerId)->delete();
    }

    public function merge(int $sourceId, int $survivorId, Model $actor): void
    {
        $byProduct = $this->lockReviews($sourceId, $survivorId)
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
            $source->forceFill(['user_id' => $survivorId, 'revision' => $source->revision + 1])->saveOrFail();
            $this->removeVotesBy($survivorId, (int) $source->id);
            $this->audit->recordTransactional((int) $source->tenant_id, 'review.customer_merged', $source, [], $actor);
        }
        $this->removeVotesBy($sourceId);
        DB::table('product_questions')->where('user_id', $sourceId)->update(['user_id' => $survivorId]);
    }

    private function lockReviews(int ...$ids): \Illuminate\Database\Eloquent\Collection
    {
        // Both identities were proved and locked by the platform account service.
        // Tenant and product remain part of each review's identity during reconciliation.
        return Review::query()->whereIn('user_id', $ids)->orderBy('id')->lockForUpdate()->get();
    }

    private function publishedAndVerified(Review $review): bool
    {
        return $review->status === ReviewStatus::APPROVED && (bool) $review->is_verified_purchase;
    }

    private function withdraw(Review $review, Model $actor): void
    {
        $paths = $review->images()->pluck('path');
        $this->audit->recordTransactional((int) $review->tenant_id, 'review.customer_disposition_withdrawn', $review, [], $actor);
        // The observer reconciles the tenant's product rating summary after deletion.
        $review->delete();
        foreach ($paths as $path) {
            PurgeReviewImage::dispatch($path)->onQueue('maintenance')->afterCommit();
        }
    }

    private function removeVotesBy(int $customerId, ?int $reviewId = null): void
    {
        $votes = DB::table('review_votes')->where('user_id', $customerId);
        if ($reviewId !== null) {
            $votes->where('review_id', $reviewId);
        }
        $reviews = Review::query()->whereIn('id', (clone $votes)->select('review_id'))
            ->orderBy('id')->lockForUpdate()->get();
        $votes->delete();

        foreach ($reviews as $review) {
            $helpful = DB::table('review_votes')->where('review_id', $review->id)
                ->where('vote', ReviewVoteType::HELPFUL->value)->count();
            $review->forceFill(['helpful_count' => $helpful])->saveOrFail();
        }
    }
}
