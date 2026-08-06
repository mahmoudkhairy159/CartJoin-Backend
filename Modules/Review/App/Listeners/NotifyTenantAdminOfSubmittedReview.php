<?php

declare(strict_types=1);

namespace Modules\Review\App\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Notification\App\Contracts\NotificationServiceInterface;
use Modules\Review\App\Enums\ReviewStatus;
use Modules\Review\App\Events\ReviewSubmitted;

/**
 * REQ-071-009 — a submitted (pending) review notifies the tenant admin over
 * database + push channels. Only fires for pending reviews; an auto-
 * approved review publishes immediately and needs no moderation nudge.
 */
final class NotifyTenantAdminOfSubmittedReview implements ShouldQueue
{
    use InteractsWithQueue;

    public int $tries = 3;

    public function __construct(
        private readonly NotificationServiceInterface $notifications,
    ) {}

    public function handle(ReviewSubmitted $event): void
    {
        // Auto-approved reviews don't need a moderation nudge — they're
        // already visible.
        if ($event->review->status !== ReviewStatus::PENDING) {
            return;
        }

        $tenantId = (int) $event->review->tenant_id;

        $this->notifications->sendToTenant(
            $tenantId,
            trans('review::app.notifications.submitted-title'),
            trans('review::app.notifications.submitted-message', [
                'product_id' => (int) $event->review->product_id,
            ]),
            ['database'],
            [
                'tenant_id' => $tenantId,
                'review_id' => (int) $event->review->id,
                'product_id' => (int) $event->review->product_id,
            ],
        );
    }
}
