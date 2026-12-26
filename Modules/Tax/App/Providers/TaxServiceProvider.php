<?php

declare(strict_types=1);

namespace Modules\Tax\App\Providers;

use Modules\Tax\App\Contracts\TaxRepositoryInterface;
use Modules\Tax\App\Contracts\TaxResolverInterface;
use Modules\Tax\App\Contracts\TaxServiceInterface;
use Modules\Tax\App\Models\Tax;
use Modules\Tax\App\Observers\TaxObserver;
use Modules\Tax\App\Repositories\TaxRepository;
use Modules\Tax\App\Services\TaxResolverService;
use Modules\Tax\App\Services\TaxService;
use Nwidart\Modules\Support\ModuleServiceProvider;

class TaxServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Tax';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'tax';

    /**
     * Provider classes to register.
     *
     * @var string[]
     */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    /**
     * Boot the module.
     */
    public function boot(): void
    {
        parent::boot();

        $this->registerObservers();
    }

    /**
     * Register the service provider.
     */
    public function register(): void
    {
        parent::register();

        $this->registerServices();
    }

    /**
     * TaxObserver mirrors the tenant's effective rate onto
     * `tenant_settings.tax_rate` after every tax write.
     */
    protected function registerObservers(): void
    {
        Tax::observe(TaxObserver::class);
    }

    /**
     * Bind service contracts to their concrete implementations.
     */
    protected function registerServices(): void
    {
        $this->app->bind(TaxRepositoryInterface::class, TaxRepository::class);
        $this->app->bind(TaxServiceInterface::class, TaxService::class);

        // REQ-054-002 — producer-owned rate-resolution contract consumed by
        // Modules\Pricing's TaxStage (constitution Principle II). Bound next
        // to the CRUD service binding, same pattern as Coupon's
        // CouponPriceResolverInterface.
        $this->app->bind(TaxResolverInterface::class, TaxResolverService::class);
    }

    /**
     * Register config. Delegates to the parent for normal module config,
     * then merges ACL definitions into the global acl/tenant-acl keys.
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
    }
}
