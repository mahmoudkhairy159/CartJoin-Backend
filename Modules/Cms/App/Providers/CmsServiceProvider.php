<?php

declare(strict_types=1);

namespace Modules\Cms\App\Providers;

use Modules\Cms\App\Contracts\CmsPageServiceInterface;
use Modules\Cms\App\Contracts\ContentBlockServiceInterface;
use Modules\Cms\App\Contracts\NavigationMenuServiceInterface;
use Modules\Cms\App\Services\CmsPageService;
use Modules\Cms\App\Services\ContentBlockService;
use Modules\Cms\App\Services\NavigationMenuService;
use Nwidart\Modules\Support\ModuleServiceProvider;

class CmsServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Cms';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'cms';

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
        $this->app->bind(CmsPageServiceInterface::class, CmsPageService::class);
        $this->app->bind(ContentBlockServiceInterface::class, ContentBlockService::class);
        $this->app->bind(NavigationMenuServiceInterface::class, NavigationMenuService::class);
    }

    /**
     * Register config. Delegates to the parent for normal module config, then
     * merges the ACL definitions into the global acl/tenant-acl keys so every
     * permission the module's routes gate on is discoverable (REQ-043-006).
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
