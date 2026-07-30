<?php

namespace Modules\Coupon\App\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Modules\Coupon\App\Contracts\CouponPriceResolverInterface;
use Modules\Coupon\App\Services\CouponPriceResolver;
use Nwidart\Modules\Support\ModuleServiceProvider;

class CouponServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Coupon';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'coupon';

    /**
     * Command classes to register.
     *
     * @var string[]
     */
    // protected array $commands = [];

    /**
     * Provider classes to register.
     *
     * @var string[]
     */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    public function register(): void
    {
        parent::register();

        $this->registerServices();
    }

    /**
     * Bind service contracts to their concrete implementations.
     *
     * CouponPriceResolverInterface is the read contract price-computing
     * consumers (Modules\Pricing) depend on instead of importing Coupon's
     * Eloquent models — see 036-pricing-audit, mirroring the FlashSale module's
     * FlashSalePriceResolverInterface.
     */
    protected function registerServices(): void
    {
        $this->app->bind(CouponPriceResolverInterface::class, CouponPriceResolver::class);
    }

    /**
     * Define module schedules.
     *
     * @param  $schedule
     */
    // protected function configureSchedules(Schedule $schedule): void
    // {
    //     $schedule->command('inspire')->hourly();
    // }
}
