<?php

declare(strict_types=1);

namespace Modules\Category\App\Providers;

use Modules\Category\App\Contracts\CategoryRepositoryInterface;
use Modules\Category\App\Contracts\CategoryServiceInterface;
use Modules\Category\App\Repositories\CategoryRepository;
use Modules\Category\App\Services\CategoryService;
use Nwidart\Modules\Support\ModuleServiceProvider;

class CategoryServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Category';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'category';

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
        $this->app->bind(CategoryRepositoryInterface::class, CategoryRepository::class);
        $this->app->bind(CategoryServiceInterface::class, CategoryService::class);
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
