<?php

namespace Modules\Admin\App\Providers;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Observers\AdminObserver;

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
        // Bind Service Interfaces to Implementations
        $this->app->bind(
            \Modules\Admin\App\Contracts\AdminServiceInterface::class,
            \Modules\Admin\App\Services\AdminService::class
        );

        $this->app->bind(
            \Modules\Admin\App\Contracts\AuthServiceInterface::class,
            \Modules\Admin\App\Services\AuthService::class
        );

        $this->app->bind(
            \Modules\Admin\App\Contracts\RoleServiceInterface::class,
            \Modules\Admin\App\Services\RoleService::class
        );

        $this->app->bind(
            \Modules\Admin\App\Contracts\PermissionServiceInterface::class,
            \Modules\Admin\App\Services\PermissionService::class
        );

        $this->app->bind(
            \Modules\Admin\App\Contracts\PasswordResetServiceInterface::class,
            \Modules\Admin\App\Services\PasswordResetService::class
        );

        // Scoped so the per-request contract-ID cache is fresh on every request
        // (important under Octane's persistent worker processes).
        $this->app->scoped(\Modules\Admin\App\Services\AdminTenantContractAccessService::class);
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
        ]);
        // $this->commands([]);
    }

    /**
     * Register command Schedules.
     */
    protected function registerCommandSchedules(): void
    {
        $this->app->booted(function () {
            // $schedule = $this->app->make(Schedule::class);
            // $schedule->command('offers:notify-admins-expiring')->daily()->runInBackground();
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
