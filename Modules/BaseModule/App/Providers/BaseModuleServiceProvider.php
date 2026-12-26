<?php

declare(strict_types=1);

namespace Modules\BaseModule\App\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Modules\BaseModule\App\Contracts\BaseServiceInterface;
use Modules\BaseModule\App\Contracts\PlatformSpreadsheetJobRepositoryInterface;
use Modules\BaseModule\App\Repositories\PlatformSpreadsheetJobRepository;
use Modules\BaseModule\App\Services\BaseService;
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
        // Bind Service Interface to Implementation
        $this->app->bind(
            BaseServiceInterface::class,
            BaseService::class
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
