<?php

declare(strict_types=1);

namespace Modules\Review\App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\Admin\App\Models\Admin;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\Review\App\Contracts\ProductQuestionRepositoryInterface;
use Modules\Review\App\Contracts\ReviewModerationServiceInterface;
use Modules\Review\App\Contracts\ReviewRepositoryInterface;
use Modules\Review\App\Enums\ProductQuestionStatus;
use Modules\Review\App\Enums\ReviewMediaStatus;
use Modules\Review\App\Enums\ReviewModerationAction;
use Modules\Review\App\Enums\ReviewStatus;
use Modules\Review\App\Events\ReviewModerated;
use Modules\Review\App\Exceptions\ReviewConflictException;
use Modules\Review\App\Models\ProductQuestion;
use Modules\Review\App\Models\Review;
use Modules\Tenant\App\Models\Tenant;

/**
 * The moderation surface: the only authority that moves a review's `status`
 * after submission. Every to/from-`approved` transition recomputes the
 * product's rating summary atomically (REQ-071-003) via the observer, so the
 * summary can never drift from the approved-review ground truth.
 */
class ReviewModerationService implements ReviewModerationServiceInterface
{
    public function __construct(
        protected readonly ReviewRepositoryInterface $reviewRepository,
        protected readonly ProductQuestionRepositoryInterface $questionRepository,
    ) {}

    public function approve(Review $review, ?int $expectedRevision = null, ?Model $actor = null, ?string $reason = null): Review
    {
        return $this->transition($review, ReviewModerationAction::Approve, $expectedRevision, $actor, $reason);
    }

    public function reject(Review $review, string $reason, ?int $expectedRevision = null, ?Model $actor = null): Review
    {
        // Rejection never carries over to the public summary; if the review
        // was previously approved, the to/from-approved recomputation
        // decrements it correctly.
        return $this->transition($review, ReviewModerationAction::Reject, $expectedRevision, $actor, $reason);
    }

    public function hide(Review $review, string $reason, int $expectedRevision, Admin $actor): Review
    {
        return $this->transition($review, ReviewModerationAction::PlatformHide, $expectedRevision, $actor, $reason);
    }

    public function restore(Review $review, string $reason, int $expectedRevision, Admin $actor): Review
    {
        return $this->transition($review, ReviewModerationAction::PlatformRestore, $expectedRevision, $actor, $reason);
    }

    public function autoApprove(int $tenantId): bool
    {
        return $this->reviewRepository->autoApprove($tenantId);
    }

    public function updateAutoApprove(int $tenantId, bool $autoApprove): void
    {
        $this->reviewRepository->updateAutoApprove($tenantId, $autoApprove);
    }

    public function inboxInvitationsEnabled(int $tenantId): bool
    {
        return $this->reviewRepository->inboxInvitationsEnabled($tenantId);
    }

    public function updateSettings(int $tenantId, bool $autoApprove, ?bool $inboxInvitations, Model $actor): void
    {
        DB::transaction(function () use ($tenantId, $autoApprove, $inboxInvitations, $actor): void {
            Tenant::withoutActiveScope()->whereKey($tenantId)->lockForUpdate()->firstOrFail();
            $this->updateAutoApprove($tenantId, $autoApprove);
            if ($inboxInvitations !== null && $inboxInvitations !== $this->inboxInvitationsEnabled($tenantId)) {
                $settings = $this->reviewRepository->updateInboxInvitations($tenantId, $inboxInvitations);
                app(AuditLogServiceInterface::class)->recordTransactional(
                    $tenantId, 'review.inbox_invitation_setting_changed', $settings, ['enabled' => $inboxInvitations], $actor,
                );
            }
        }, 3);
    }

    public function publishQuestion(ProductQuestion $question): ProductQuestion
    {
        return $this->questionRepository->update(
            ['status' => ProductQuestionStatus::PUBLISHED],
            (int) $question->id,
        );
    }

    public function hideQuestion(ProductQuestion $question): ProductQuestion
    {
        return $this->questionRepository->update(
            ['status' => ProductQuestionStatus::HIDDEN],
            (int) $question->id,
        );
    }

    private function transition(
        Review $review,
        ReviewModerationAction $action,
        ?int $expectedRevision,
        ?Model $actor,
        ?string $reason,
    ): Review {
        return DB::transaction(function () use ($review, $action, $expectedRevision, $actor, $reason): Review {
            $locked = $this->reviewRepository->lockReview($review);
            if ($locked->revision !== ($expectedRevision ?? $review->revision)) {
                throw new ReviewConflictException('stale_revision');
            }
            $from = $locked->status;
            $to = match ($action) {
                ReviewModerationAction::Approve => $from === ReviewStatus::PENDING ? ReviewStatus::APPROVED : null,
                ReviewModerationAction::Reject => in_array($from, [ReviewStatus::PENDING, ReviewStatus::APPROVED], true)
                    ? ReviewStatus::REJECTED : null,
                ReviewModerationAction::PlatformHide => $from !== ReviewStatus::HIDDEN ? ReviewStatus::HIDDEN : null,
                ReviewModerationAction::PlatformRestore => $from === ReviewStatus::HIDDEN ? ReviewStatus::PENDING : null,
                default => null,
            };
            if ($to === null) {
                throw new ReviewConflictException('invalid_transition');
            }
            if ($to === ReviewStatus::APPROVED) {
                if ($locked->images()->where('media_status', ReviewMediaStatus::Processing->value)->exists()) {
                    throw new ReviewConflictException('media_processing');
                }
                $locked->images()->where('media_status', ReviewMediaStatus::Ready->value)
                    ->update(['media_status' => ReviewMediaStatus::Approved->value]);
            }

            $locked->update(['status' => $to, 'revision' => $locked->revision + 1]);
            $this->reviewRepository->recordModeration($locked, $action, $from, $to, $actor, $reason);
            if ($to !== ReviewStatus::PENDING) {
                DB::afterCommit(fn () => ReviewModerated::dispatch(
                    $locked, $from, $to, $to === ReviewStatus::APPROVED, $to === ReviewStatus::REJECTED ? $reason : null,
                ));
            }

            return $locked;
        }, 3);
    }
}
