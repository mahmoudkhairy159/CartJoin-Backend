<?php

declare(strict_types=1);

namespace Modules\Notification\App\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Modules\Inventory\App\Events\LowStockThresholdReached;
use Modules\Notification\App\Listeners\RecordLowStockNotification;
use Modules\Notification\App\Listeners\RecordOrderNotifications;
use Modules\Order\App\Events\OrderCancelled;
use Modules\Order\App\Events\OrderConfirmed;
use Modules\Order\App\Events\OrderPlaced;
use Modules\Refund\App\Events\RefundSucceeded;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event handler mappings for the application.
     *
     * @var array<string, array<int, string>>
     */
    protected $listen = [
        OrderPlaced::class => [RecordOrderNotifications::class.'@placed'],
        OrderConfirmed::class => [RecordOrderNotifications::class.'@confirmed'],
        OrderCancelled::class => [RecordOrderNotifications::class.'@cancelled'],
        RefundSucceeded::class => [RecordOrderNotifications::class.'@refunded'],
        LowStockThresholdReached::class => [RecordLowStockNotification::class],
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
