<?php

declare(strict_types=1);

namespace Modules\Brand\App\Providers;

use Modules\Brand\App\Contracts\BrandRepositoryInterface;
use Modules\Brand\App\Contracts\BrandServiceInterface;
use Modules\Brand\App\Repositories\BrandRepository;
use Modules\Brand\App\Services\BrandService;
use Nwidart\Modules\Support\ModuleServiceProvider;

class BrandServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Brand';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'brand';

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

    /**
     * Register the service provider.
     */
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
        $this->app->bind(BrandRepositoryInterface::class, BrandRepository::class);
        $this->app->bind(BrandServiceInterface::class, BrandService::class);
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
}
