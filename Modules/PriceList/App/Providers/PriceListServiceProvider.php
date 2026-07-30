<?php

namespace Modules\PriceList\App\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Modules\PriceList\App\Contracts\PriceListResolverInterface;
use Modules\PriceList\App\Services\PriceListResolver;
use Nwidart\Modules\Support\ModuleServiceProvider;

class PriceListServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'PriceList';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'pricelist';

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
     * PriceListResolverInterface is the read contract price-computing consumers
     * (Modules\Pricing) depend on instead of importing PriceList's Eloquent
     * models — see 036-pricing-audit, mirroring the FlashSale module's
     * FlashSalePriceResolverInterface.
     */
    protected function registerServices(): void
    {
        $this->app->bind(PriceListResolverInterface::class, PriceListResolver::class);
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
