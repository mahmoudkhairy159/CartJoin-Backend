<?php

declare(strict_types=1);

namespace Modules\Review\App\Contracts;

use Modules\Review\App\Models\ReviewResponse;

interface ReviewResponseRepositoryInterface
{
    public function create(array $data): ReviewResponse;

    public function vendorReplyExistsForReview(int $reviewId): bool;
}
