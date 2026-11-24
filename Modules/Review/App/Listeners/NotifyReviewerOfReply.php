<?php

declare(strict_types=1);

namespace Modules\Review\App\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Notification\App\Contracts\NotificationServiceInterface;
use Modules\Review\App\Events\ReviewReplied;
use Modules\User\App\Models\User;

/**
 * REQ-071-009 — when a vendor or tenant replies to a review, the reviewer is
 * emailed so they see the response (doc's Notifications table: "Merchant
 * replies → Reviewer → email").
 */
final class NotifyReviewerOfReply implements ShouldQueue
{
    use InteractsWithQueue;

    public int $tries = 3;

    public function __construct(
        private readonly NotificationServiceInterface $notifications,
    ) {}

    public function handle(ReviewReplied $event): void
    {
        $review = $event->review;
        $user = User::find($review->user_id);

        if ($user === null) {
            return;
        }

        $this->notifications->sendToUser(
            $user,
            trans('review::app.notifications.reply-title'),
            trans('review::app.notifications.reply-message'),
            ['email', 'database'],
            [
                '_notification_tenant_id' => (int) $review->tenant_id,
                '_notification_source_key' => 'review-reply:'.$event->response->id,
                'tenant_id' => (int) $review->tenant_id,
                'review_id' => (int) $review->id,
                'response_id' => (int) $event->response->id,
            ],
        );
    }
}
