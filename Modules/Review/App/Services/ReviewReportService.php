<?php

declare(strict_types=1);

namespace Modules\Review\App\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\Review\App\Contracts\ReviewReportRepositoryInterface;
use Modules\Review\App\Contracts\ReviewReportServiceInterface;
use Modules\Review\App\Contracts\ReviewRepositoryInterface;
use Modules\Review\App\Enums\ReviewReportReason;
use Modules\Review\App\Enums\ReviewStatus;
use Modules\Review\App\Models\Review;

final class ReviewReportService implements ReviewReportServiceInterface
{
    public function __construct(
        private readonly ReviewReportRepositoryInterface $reports,
        private readonly ReviewRepositoryInterface $reviews,
        private readonly AuditLogServiceInterface $audit,
    ) {}

    public function report(Review $review, int $reporterId, ReviewReportReason $reason): void
    {
        DB::transaction(function () use ($review, $reporterId, $reason): void {
            $locked = $this->reviews->lockReview($review);
            abort_unless($locked->status === ReviewStatus::APPROVED, 404);

            $this->reports->record($locked, $reporterId, $reason);
        }, 3);
    }

    public function open(int $tenantId, ?int $reviewId): LengthAwarePaginator
    {
        return $this->reports->open($tenantId, $reviewId);
    }

    public function resolve(int $tenantId, int $id, Model $actor): void
    {
        DB::transaction(function () use ($tenantId, $id, $actor): void {
            $report = $this->reports->lock($tenantId, $id);
            if ($report->resolved_at !== null) {
                return;
            }
            $report->update(['resolved_at' => now()]);
            $this->audit->recordTransactional($tenantId, 'review_report.resolved', $report, [
                'review_id' => $report->review_id,
                'reason' => $report->reason->value,
            ], $actor);
        }, 3);
    }
}
