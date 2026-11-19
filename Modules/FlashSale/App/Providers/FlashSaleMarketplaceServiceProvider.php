<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Modules\FlashSale\App\Console\ReconcileFlashSaleCounts;
use Modules\FlashSale\App\Contracts\FlashSaleMarketplaceInterface;
use Modules\FlashSale\App\Contracts\FlashSaleReminderInterface;
use Modules\FlashSale\App\Jobs\DispatchDueFlashSaleNotices;
use Modules\FlashSale\App\Services\FlashSaleMarketplaceService;
use Modules\FlashSale\App\Services\FlashSaleReminderService;

final class FlashSaleMarketplaceServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(FlashSaleMarketplaceInterface::class, FlashSaleMarketplaceService::class);
        $this->app->bind(FlashSaleReminderInterface::class, FlashSaleReminderService::class);
        $this->mergeConfigFrom(module_path('FlashSale', 'config/vendor_acl.php'), 'vendor-acl');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([ReconcileFlashSaleCounts::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->job(new DispatchDueFlashSaleNotices)->name('flash-sales:deliver-reminders')
                ->everyMinute()->onOneServer()->withoutOverlapping();
        });
    }
}
