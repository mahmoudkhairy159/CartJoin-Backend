<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Modules\Inventory\App\Events\LowStockThresholdReached;
use Modules\Inventory\App\Events\StockReleased;
use Modules\Inventory\App\Listeners\NotifyLowStockThresholdReached;
use Modules\Inventory\App\Listeners\NotifyStockReleased;

class EventServiceProvider extends ServiceProvider
{
    protected $listen = [
        LowStockThresholdReached::class => [
            NotifyLowStockThresholdReached::class,
        ],
        StockReleased::class => [
            NotifyStockReleased::class,
        ],
    ];

    protected static $shouldDiscoverEvents = false;

    protected function configureEmailVerification(): void {}
}
