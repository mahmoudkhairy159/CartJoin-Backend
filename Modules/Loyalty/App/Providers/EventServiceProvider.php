<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Modules\Loyalty\App\Listeners\ApplyRefundLoyaltyCompensation;
use Modules\Loyalty\App\Listeners\AwardDeliveredOrderLoyalty;
use Modules\Loyalty\App\Listeners\ReconcilePaidOrderRewards;
use Modules\Order\App\Events\OrderDelivered;
use Modules\Payment\App\Events\PaymentSucceeded;
use Modules\Refund\App\Events\RefundSucceeded;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event handler mappings for the application.
     *
     * @var array<string, array<int, string>>
     */
    protected $listen = [
        OrderDelivered::class => [AwardDeliveredOrderLoyalty::class],
        RefundSucceeded::class => [ApplyRefundLoyaltyCompensation::class],
        PaymentSucceeded::class => [ReconcilePaidOrderRewards::class],
    ];

    /**
     * Indicates if events should be discovered.
     *
     * @var bool
     */
    protected static $shouldDiscoverEvents = true;
}
