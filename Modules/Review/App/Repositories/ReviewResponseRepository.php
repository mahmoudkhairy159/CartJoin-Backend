<?php

declare(strict_types=1);

namespace Modules\Review\App\Repositories;

use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Review\App\Contracts\ReviewResponseRepositoryInterface;
use Modules\Review\App\Models\ReviewResponse;

class ReviewResponseRepository extends CustomBaseRepository implements ReviewResponseRepositoryInterface
{
    public function model(): string
    {
        return ReviewResponse::class;
    }

    public function fileFields(): array
    {
        return [];
    }

    public function create(array $data): ReviewResponse
    {
        return parent::createOne($data);
    }

    /**
     * Has this replier already replied to this review? The one-reply-per-
     * review-per-replier rule (REQ-071-004) is enforced by a uniqueness
     * check here, surfaced as a 422 not a 500.
     */
    public function existsForReview(int $reviewId, string $replierType, int $replierId): bool
    {
        return ReviewResponse::where('review_id', $reviewId)
            ->where('replier_type', $replierType)
            ->where('replier_id', $replierId)
            ->exists();
    }

    /**
     * Has any vendor already replied to this review? A tenant store-reply and
     * a vendor reply may coexist, but only one vendor reply per review.
     */
    public function vendorReplyExistsForReview(int $reviewId): bool
    {
        return ReviewResponse::where('review_id', $reviewId)
            ->where('replier_type', ReviewResponse::VENDOR_REPLIER_TYPE)
            ->exists();
    }
}
