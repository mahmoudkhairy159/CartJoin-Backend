<?php

declare(strict_types=1);

namespace Modules\Admin\App\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use Modules\Admin\App\Console\Commands\BootstrapAdminCommand;
use Modules\Admin\App\Console\Commands\PruneAdminExportJobsCommand;
use Modules\Admin\App\Console\Commands\ReconcileAdminExportsCommand;
use Modules\Admin\App\Contracts\AdminOtpRepositoryInterface;
use Modules\Admin\App\Contracts\AdminRepositoryInterface;
use Modules\Admin\App\Contracts\AdminServiceInterface;
use Modules\Admin\App\Contracts\PermissionRepositoryInterface;
use Modules\Admin\App\Contracts\PermissionServiceInterface;
use Modules\Admin\App\Contracts\RoleRepositoryInterface;
use Modules\Admin\App\Contracts\RoleServiceInterface;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Observers\AdminObserver;
use Modules\Admin\App\Repositories\AdminOtpRepository;
use Modules\Admin\App\Repositories\AdminRepository;
use Modules\Admin\App\Repositories\PermissionRepository;
use Modules\Admin\App\Repositories\RoleRepository;
use Modules\Admin\App\Services\AdminService;
use Modules\Admin\App\Services\PermissionService;
use Modules\Admin\App\Services\RoleService;

class AdminServiceProvider extends ServiceProvider
{
    protected string $moduleName = 'Admin';

    protected string $moduleNameLower = 'admin';

    /**
     * Boot the application events.
     */
    public function boot(): void
    {
        $this->registerCommands();
        $this->registerCommandSchedules();
        $this->registerTranslations();
        $this->registerConfig();
        $this->registerViews();
        $this->loadMigrationsFrom(module_path($this->moduleName, 'Database/migrations'));
        $this->registerObservers();
    }

    /**
     * Register the service provider.
     */
    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
        $this->app->register(EventServiceProvider::class);

        $this->registerServices();
    }

    /**
     * Register services for dependency injection
     */
    protected function registerServices(): void
    {
        $this->app->bind(AdminRepositoryInterface::class, AdminRepository::class);
        $this->app->bind(PermissionRepositoryInterface::class, PermissionRepository::class);
        $this->app->bind(RoleRepositoryInterface::class, RoleRepository::class);
        $this->app->bind(AdminOtpRepositoryInterface::class, AdminOtpRepository::class);
        // Bind Service Interfaces to Implementations
        $this->app->bind(
            AdminServiceInterface::class,
            AdminService::class
        );

        $this->app->bind(
            RoleServiceInterface::class,
            RoleService::class
        );

        $this->app->bind(
            PermissionServiceInterface::class,
            PermissionService::class
        );

    }

    /**
     * Register observers.
     */
    protected function registerObservers(): void
    {
        Admin::observe(AdminObserver::class);
    }

    /**
     * Register commands in the format of Command::class
     */
    protected function registerCommands(): void
    {
        $this->commands([
            BootstrapAdminCommand::class,
            PruneAdminExportJobsCommand::class,
            ReconcileAdminExportsCommand::class,
        ]);
    }

    /**
     * Register command Schedules.
     */
    protected function registerCommandSchedules(): void
    {
        $this->app->booted(function () {
            $schedule = $this->app->make(Schedule::class);
            $schedule->command(ReconcileAdminExportsCommand::class)->everyFiveMinutes()->onOneServer()->withoutOverlapping();
            $schedule->command(PruneAdminExportJobsCommand::class)
                ->hourly()
                ->onOneServer()
                ->withoutOverlapping();
        });
    }

    /**
     * Register translations.
     */
    public function registerTranslations(): void
    {
        $langPath = resource_path('lang/modules/'.$this->moduleNameLower);

        if (is_dir($langPath)) {
            $this->loadTranslationsFrom($langPath, $this->moduleNameLower);
            $this->loadJsonTranslationsFrom($langPath);
        } else {
            $this->loadTranslationsFrom(module_path($this->moduleName, 'lang'), $this->moduleNameLower);
            $this->loadJsonTranslationsFrom(module_path($this->moduleName, 'lang'));
        }
    }

    /**
     * Register config.
     */
    protected function registerConfig(): void
    {
        $this->publishes([module_path($this->moduleName, 'config/config.php') => config_path($this->moduleNameLower.'.php')], 'config');
        $this->mergeConfigFrom(module_path($this->moduleName, 'config/config.php'), $this->moduleNameLower);

        $this->mergeConfigFrom(
            module_path($this->moduleName, 'config/acl.php'),
            'acl'
        );
    }

    /**
     * Register views.
     */
    public function registerViews(): void
    {
        $viewPath = resource_path('views/modules/'.$this->moduleNameLower);
        $sourcePath = module_path($this->moduleName, 'resources/views');

        $this->publishes([$sourcePath => $viewPath], ['views', $this->moduleNameLower.'-module-views']);

        $this->loadViewsFrom(array_merge($this->getPublishableViewPaths(), [$sourcePath]), $this->moduleNameLower);

        $componentNamespace = str_replace('/', '\\', config('modules.namespace').'\\'.$this->moduleName.'\\'.config('modules.paths.generator.component-class.path'));
        Blade::componentNamespace($componentNamespace, $this->moduleNameLower);
    }

    /**
     * Get the services provided by the provider.
     */
    public function provides(): array
    {
        return [];
    }

    private function getPublishableViewPaths(): array
    {
        $paths = [];
        foreach (config('view.paths') as $path) {
            if (is_dir($path.'/modules/'.$this->moduleNameLower)) {
                $paths[] = $path.'/modules/'.$this->moduleNameLower;
            }
        }

        return $paths;
    }

    protected function mergeConfigFrom($path, $key)
    {
        $config = $this->app->make('config');

        $config->set($key, array_merge(
            require $path,
            $config->get($key, [])
        ));
    }
}
