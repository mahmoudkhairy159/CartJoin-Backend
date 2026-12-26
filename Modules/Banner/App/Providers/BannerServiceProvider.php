<?php

declare(strict_types=1);

namespace Modules\Banner\App\Providers;

use Modules\Banner\App\Contracts\BannerDestinationRepositoryInterface;
use Modules\Banner\App\Contracts\BannerDestinationServiceInterface;
use Modules\Banner\App\Contracts\BannerRepositoryInterface;
use Modules\Banner\App\Contracts\BannerServiceInterface;
use Modules\Banner\App\Repositories\BannerDestinationRepository;
use Modules\Banner\App\Repositories\BannerRepository;
use Modules\Banner\App\Services\BannerDestinationService;
use Modules\Banner\App\Services\BannerService;
use Nwidart\Modules\Support\ModuleServiceProvider;

class BannerServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Banner';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'banner';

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
        $this->app->bind(BannerDestinationRepositoryInterface::class, BannerDestinationRepository::class);
        $this->app->bind(BannerRepositoryInterface::class, BannerRepository::class);
        $this->app->bind(BannerDestinationServiceInterface::class, BannerDestinationService::class);
        $this->app->bind(BannerServiceInterface::class, BannerService::class);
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
