<?php

declare(strict_types=1);

namespace Modules\Faqs\App\Providers;

use Modules\Faqs\App\Console\Commands\RepairFaqContentCommand;
use Modules\Faqs\App\Contracts\FaqCategoryRepositoryInterface;
use Modules\Faqs\App\Contracts\FaqCategoryServiceInterface;
use Modules\Faqs\App\Contracts\FaqRepositoryInterface;
use Modules\Faqs\App\Contracts\FaqServiceInterface;
use Modules\Faqs\App\Repositories\FaqCategoryRepository;
use Modules\Faqs\App\Repositories\FaqRepository;
use Modules\Faqs\App\Services\FaqCategoryService;
use Modules\Faqs\App\Services\FaqService;
use Nwidart\Modules\Support\ModuleServiceProvider;

class FaqsServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Faqs';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'faqs';

    protected array $commands = [RepairFaqContentCommand::class];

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
        $this->app->bind(FaqCategoryRepositoryInterface::class, FaqCategoryRepository::class);
        $this->app->bind(FaqRepositoryInterface::class, FaqRepository::class);
        $this->app->bind(FaqServiceInterface::class, FaqService::class);
        $this->app->bind(FaqCategoryServiceInterface::class, FaqCategoryService::class);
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
