<?php

declare(strict_types=1);

namespace Modules\Review\App\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Notification\App\Contracts\NotificationServiceInterface;
use Modules\Review\App\Events\ReviewModerated;
use Modules\User\App\Models\User;

/**
 * REQ-071-009 — a moderation decision (approve/reject) notifies the reviewer
 * over the database channel. Approvals and rejections each carry their own
 * message so the buyer knows the outcome.
 */
final class NotifyReviewerOfModeration implements ShouldQueue
{
    use InteractsWithQueue;

    public int $tries = 3;

    public function __construct(
        private readonly NotificationServiceInterface $notifications,
    ) {}

    public function handle(ReviewModerated $event): void
    {
        $review = $event->review;
        if ($review->status !== $event->to || $review->revision !== ($event->revision ?? null)) {
            return;
        }
        $user = User::find($review->user_id);

        if ($user === null) {
            return;
        }

        $title = $event->approved
            ? trans('review::app.notifications.approved-title')
            : trans('review::app.notifications.rejected-title');

        $message = $event->approved
            ? trans('review::app.notifications.approved-message')
            : trans('review::app.notifications.rejected-message', [
                'reason' => $event->reason ?? trans('review::app.notifications.rejected-default-reason'),
            ]);

        $this->notifications->sendToUser(
            $user,
            $title,
            $message,
            ['database'],
            [
                '_notification_tenant_id' => (int) $review->tenant_id,
                'tenant_id' => (int) $review->tenant_id,
                'review_id' => (int) $review->id,
                'outcome' => $event->to->value,
            ],
        );
    }
}
