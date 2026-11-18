<?php

declare(strict_types=1);

namespace Modules\Review\App\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Modules\Order\App\Events\OrderDelivered;
use Modules\Review\App\Events\ReviewModerated;
use Modules\Review\App\Events\ReviewReplied;
use Modules\Review\App\Events\ReviewSubmitted;
use Modules\Review\App\Listeners\NotifyReviewerOfModeration;
use Modules\Review\App\Listeners\NotifyReviewerOfReply;
use Modules\Review\App\Listeners\NotifyTenantAdminOfSubmittedReview;
use Modules\Review\App\Listeners\QueueReviewRequestListener;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event handler mappings for the application.
     *
     * @var array<string, array<int, string>>
     */
    protected $listen = [
        // REQ-071-008 — the post-delivery review-request reminder.
        OrderDelivered::class => [
            QueueReviewRequestListener::class,
        ],
        // REQ-071-009 — moderation + reply notifications.
        ReviewSubmitted::class => [
            NotifyTenantAdminOfSubmittedReview::class,
        ],
        ReviewModerated::class => [
            NotifyReviewerOfModeration::class,
        ],
        ReviewReplied::class => [
            NotifyReviewerOfReply::class,
        ],
    ];

    /**
     * Indicates if events should be discovered.
     *
     * @var bool
     */
    protected static $shouldDiscoverEvents = true;

    /**
     * Configure the proper event listeners for email verification.
     */
    protected function configureEmailVerification(): void {}
}
