<?php

namespace Modules\FlashSale\App\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Modules\FlashSale\App\Events\FlashSaleEnded;
use Modules\FlashSale\App\Events\FlashSaleStarted;
use Modules\FlashSale\App\Listeners\BustFlashSaleEndedCache;
use Modules\FlashSale\App\Listeners\BustFlashSaleStartedCache;

class EventServiceProvider extends ServiceProvider
{
    protected $listen = [
        FlashSaleStarted::class => [
            BustFlashSaleStartedCache::class,
        ],
        FlashSaleEnded::class => [
            BustFlashSaleEndedCache::class,
        ],
    ];

    protected static $shouldDiscoverEvents = false;

    protected function configureEmailVerification(): void {}
}
