<?php

declare(strict_types=1);

namespace Modules\Core\App\Providers;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use Modules\Core\App\Contracts\ColorServiceInterface;
use Modules\Core\App\Contracts\CoreConfigServiceInterface;
use Modules\Core\App\Contracts\PresignedUploadServiceInterface;
use Modules\Core\App\Contracts\TagServiceInterface;
use Modules\Core\App\Contracts\WorkingHoursServiceInterface;
use Modules\Core\App\Models\CoreConfig;
use Modules\Core\App\Services\ColorService;
use Modules\Core\App\Services\CoreConfigService;
use Modules\Core\App\Services\PresignedUpload\PresignedUploadService;
use Modules\Core\App\Services\ReferenceDataCache;
use Modules\Core\App\Services\TagService;
use Modules\Core\App\Services\WorkingHoursService;

class CoreServiceProvider extends ServiceProvider
{
    protected string $moduleName = 'Core';

    protected string $moduleNameLower = 'core';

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
        $this->app->make(ReferenceDataCache::class)->observe(CoreConfig::class, 'core-config');
    }

    /**
     * Register the service provider.
     */
    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);

        $this->registerServices();

    }

    /**
     * Bind service interfaces to their implementations.
     */
    protected function registerServices(): void
    {
        $this->app->bind(ColorServiceInterface::class, ColorService::class);
        $this->app->bind(TagServiceInterface::class, TagService::class);
        $this->app->bind(CoreConfigServiceInterface::class, CoreConfigService::class);
        $this->app->bind(PresignedUploadServiceInterface::class, PresignedUploadService::class);
        $this->app->bind(WorkingHoursServiceInterface::class, WorkingHoursService::class);
    }

    /**
     * Register commands in the format of Command::class
     */
    protected function registerCommands(): void
    {
        // $this->commands([]);
    }

    /**
     * Register command Schedules.
     */
    protected function registerCommandSchedules(): void
    {
        // $this->app->booted(function () {
        //     $schedule = $this->app->make(Schedule::class);
        //     $schedule->command('inspire')->hourly();
        // });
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
        $this->mergeConfigFrom(
            module_path($this->moduleName, 'config/core_config.php'),
            'core_config'
        );
        $this->mergeConfigFrom(
            module_path($this->moduleName, 'config/tenant_acl.php'),
            'tenant-acl'
        );
        $this->mergeConfigFrom(
            module_path($this->moduleName, 'config/vendor_acl.php'),
            'vendor-acl'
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
