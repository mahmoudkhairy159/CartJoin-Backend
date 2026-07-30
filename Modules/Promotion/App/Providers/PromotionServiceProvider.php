<?php

namespace Modules\Promotion\App\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Modules\Promotion\App\Contracts\PromotionPriceResolverInterface;
use Modules\Promotion\App\Services\PromotionPriceResolver;
use Nwidart\Modules\Support\ModuleServiceProvider;

class PromotionServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Promotion';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'promotion';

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
     * PromotionPriceResolverInterface is the read contract price-computing
     * consumers (Modules\Pricing) depend on instead of importing Promotion's
     * Eloquent models and knowing how promotion_rules encodes product
     * targeting — see 036-pricing-audit, mirroring the FlashSale module's
     * FlashSalePriceResolverInterface.
     */
    protected function registerServices(): void
    {
        $this->app->bind(PromotionPriceResolverInterface::class, PromotionPriceResolver::class);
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
