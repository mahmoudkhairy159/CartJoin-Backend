<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Providers;

use App\Jobs\Tenancy\FanOutTenantsJob;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Modules\FlashSale\App\Contracts\FlashSaleAllocationInterface;
use Modules\FlashSale\App\Jobs\ExpireFlashSaleAllocationsJob;
use Modules\FlashSale\App\Services\FlashSaleAllocationService;

final class FlashSaleAllocationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(FlashSaleAllocationInterface::class, FlashSaleAllocationService::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
                $schedule->job(new FanOutTenantsJob(ExpireFlashSaleAllocationsJob::class), 'maintenance')
                    ->name('flash-sale:expire-allocations')->everyMinute();
            });
        }
    }
}
