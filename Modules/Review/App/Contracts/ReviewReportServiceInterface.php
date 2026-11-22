<?php

declare(strict_types=1);

namespace Modules\Review\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Modules\Review\App\Enums\ReviewReportReason;
use Modules\Review\App\Models\Review;

interface ReviewReportServiceInterface
{
    public function report(Review $review, int $reporterId, ReviewReportReason $reason): void;

    public function open(int $tenantId, ?int $reviewId): LengthAwarePaginator;

    public function resolve(int $tenantId, int $id, Model $actor): void;
}
