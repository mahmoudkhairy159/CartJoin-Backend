<?php

declare(strict_types=1);

namespace Modules\Commission\App\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Modules\Commission\App\Listeners\OnMerchantOrderFundingObserved;
use Modules\Commission\App\Listeners\OnOrderConfirmedListener;
use Modules\Order\App\Events\OrderConfirmed;
use Modules\Payment\App\Events\MerchantOrderFundingObserved;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event handler mappings for the application.
     *
     * The OrderConfirmed listener is registered explicitly rather than
     * relying on auto-discovery: it is the commission-recognition point and
     * must be wired even when discovery is misconfigured.
     *
     * @var array<string, array<int, string>>
     */
    protected $listen = [
        MerchantOrderFundingObserved::class => [OnMerchantOrderFundingObserved::class],
        OrderConfirmed::class => [
            OnOrderConfirmedListener::class,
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
