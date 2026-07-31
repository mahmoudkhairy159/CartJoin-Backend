<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Modules\FlashSale\App\Events\FlashSaleEnded;
use Modules\FlashSale\App\Events\FlashSaleStarted;
use Modules\FlashSale\App\Listeners\BustFlashSaleEndedCache;
use Modules\FlashSale\App\Listeners\BustFlashSaleStartedCache;
use Modules\FlashSale\App\Listeners\IncrementFlashSaleSoldCount;

class EventServiceProvider extends ServiceProvider
{
    protected $listen = [
        FlashSaleStarted::class => [
            BustFlashSaleStartedCache::class,
        ],
        FlashSaleEnded::class => [
            BustFlashSaleEndedCache::class,
        ],

        // Registered by string FQCN — the OrderConfirmed event class does not
        // yet exist in Modules/Order. Laravel never autoloads a string listener
        // key until the event is dispatched, so this is inert and safe. Once
        // Order emits OrderConfirmed, the listener will activate automatically.
        // Contract: documentation/planning/10-events-jobs-queues.md.
        'Modules\Order\App\Events\OrderConfirmed' => [
            IncrementFlashSaleSoldCount::class,
        ],
    ];

    protected static $shouldDiscoverEvents = false;

    protected function configureEmailVerification(): void {}
}
