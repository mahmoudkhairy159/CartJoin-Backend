<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Providers;

use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\Pricing\App\Contracts\BuyerPriceQuoteServiceInterface;
use Modules\Pricing\App\Contracts\PriceResolverInterface;
use Modules\Pricing\App\Contracts\ProductPriceScopeRepositoryInterface;
use Modules\Pricing\App\Contracts\ProductPriceServiceInterface;
use Modules\Pricing\App\Contracts\StaffPriceListPreviewInterface;
use Modules\Pricing\App\Repositories\ProductPriceRepository;
use Modules\Pricing\App\Repositories\ProductPriceScopeRepository;
use Modules\Pricing\App\Services\BuyerPriceQuoteService;
use Modules\Pricing\App\Services\PriceResolver;
use Modules\Pricing\App\Services\ProductPriceService;
use Modules\Pricing\App\Services\StaffPriceListPreviewService;
use Nwidart\Modules\Support\ModuleServiceProvider;

class PricingServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Pricing';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'pricing';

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
     */
    protected function registerServices(): void
    {
        $this->app->when(ProductPriceService::class)->needs(CrudRepositoryInterface::class)->give(ProductPriceRepository::class);
        $this->app->bind(ProductPriceServiceInterface::class, ProductPriceService::class);
        $this->app->bind(ProductPriceScopeRepositoryInterface::class, ProductPriceScopeRepository::class);
        $this->app->bind(PriceResolverInterface::class, PriceResolver::class);
        $this->app->bind(BuyerPriceQuoteServiceInterface::class, BuyerPriceQuoteService::class);
        $this->app->bind(StaffPriceListPreviewInterface::class, StaffPriceListPreviewService::class);
    }

    /**
     * Register config. Delegates to the parent for normal module config,
     * then merges ACL definitions into the global acl/tenant-acl/vendor-acl keys.
     */
    protected function registerConfig(): void
    {
        parent::registerConfig();

        $this->mergeConfigFrom(
            module_path($this->name, 'config/acl.php'),
            'acl'
        );

        $this->mergeConfigFrom(
            module_path($this->name, 'config/tenant_acl.php'),
            'tenant-acl'
        );

        $this->mergeConfigFrom(
            module_path($this->name, 'config/vendor_acl.php'),
            'vendor-acl'
        );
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
