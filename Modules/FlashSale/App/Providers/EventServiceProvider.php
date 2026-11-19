<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Modules\FlashSale\App\Listeners\IncrementFlashSaleSoldCount;

class EventServiceProvider extends ServiceProvider
{
    protected $listen = [
        'Modules\Order\App\Events\OrderConfirmed' => [
            IncrementFlashSaleSoldCount::class,
        ],
    ];

    protected static $shouldDiscoverEvents = false;

    protected function configureEmailVerification(): void {}
}
