<?php

declare(strict_types=1);

namespace Modules\Review\App\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Order\App\Events\OrderDelivered;
use Modules\Review\App\Jobs\SendReviewRequestJob;

/**
 * On delivery, schedule a review-request reminder to the buyer a minimum of
 * 3 days later (REQ-071-008 / doc's Business Rules). Delegates the actual
 * notification + idempotency to `SendReviewRequestJob`, which is released
 * back onto the queue with the configured delay. After-commit so a rolled-
 * back delivery transition never queues a reminder.
 */
final class QueueReviewRequestListener implements ShouldQueue
{
    use InteractsWithQueue;

    public int $tries = 3;

    public bool $afterCommit = true;

    public function handle(OrderDelivered $event): void
    {
        if ($event->isTest ?? false) {
            return;
        }
        SendReviewRequestJob::dispatch($event->order);
    }
}
