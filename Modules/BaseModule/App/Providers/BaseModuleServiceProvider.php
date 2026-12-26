<?php

declare(strict_types=1);

namespace Modules\BaseModule\App\Providers;

use Modules\BaseModule\App\Contracts\PlatformSpreadsheetJobRepositoryInterface;
use Modules\BaseModule\App\Repositories\PlatformSpreadsheetJobRepository;
use Nwidart\Modules\Support\ModuleServiceProvider;

class BaseModuleServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'BaseModule';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'basemodule';

    /**
     * Provider classes to register.
     *
     * @var string[]
     */
    protected array $providers = [
        EventServiceProvider::class,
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
     * Register services for dependency injection.
     */
    protected function registerServices(): void
    {
        $this->app->bind(PlatformSpreadsheetJobRepositoryInterface::class, PlatformSpreadsheetJobRepository::class);
    }
}
