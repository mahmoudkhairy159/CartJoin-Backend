<?php

declare(strict_types=1);

namespace Modules\Review\App\Repositories;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Review\App\Contracts\ReviewReportRepositoryInterface;
use Modules\Review\App\Enums\ReviewReportReason;
use Modules\Review\App\Models\Review;
use Modules\Review\App\Models\ReviewReport;

final class ReviewReportRepository extends CustomBaseRepository implements ReviewReportRepositoryInterface
{
    public function model(): string
    {
        return ReviewReport::class;
    }

    public function record(Review $review, int $reporterId, ReviewReportReason $reason): void
    {
        $report = ReviewReport::query()->firstOrCreate([
            'tenant_id' => $review->tenant_id,
            'review_id' => $review->id,
            'reporter_id' => $reporterId,
        ], ['reason' => $reason]);
        if (! $report->exists) {
            throw new \RuntimeException('ReviewReport creation was rejected.');
        }
    }

    public function open(int $tenantId, ?int $reviewId): LengthAwarePaginator
    {
        return ReviewReport::query()->where('tenant_id', $tenantId)->whereNull('resolved_at')
            ->when($reviewId !== null, fn ($query) => $query->where('review_id', $reviewId))
            ->orderByDesc('id')->paginate(25);
    }

    public function lock(int $tenantId, int $id): ReviewReport
    {
        return ReviewReport::query()->where('tenant_id', $tenantId)->lockForUpdate()->findOrFail($id);
    }

    public function markResolved(ReviewReport $report): void
    {
        if (! $report->update(['resolved_at' => now()])) {
            throw new \RuntimeException('ReviewReport resolution was rejected.');
        }
    }
}
