<?php

declare(strict_types=1);

namespace Modules\Review\App\Contracts;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Review\App\Enums\ReviewReportReason;
use Modules\Review\App\Models\Review;
use Modules\Review\App\Models\ReviewReport;

interface ReviewReportRepositoryInterface
{
    public function record(Review $review, int $reporterId, ReviewReportReason $reason): void;

    public function open(int $tenantId, ?int $reviewId): LengthAwarePaginator;

    public function lock(int $tenantId, int $id): ReviewReport;

    public function markResolved(ReviewReport $report): void;
}
