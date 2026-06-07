<?php

namespace Modules\Tenant\App\Providers;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use Modules\Tenant\App\Contracts\TenantAdminServiceInterface;
use Modules\Tenant\App\Contracts\TenantBranchServiceInterface;
use Modules\Tenant\App\Contracts\TenantContractServiceInterface;
use Modules\Tenant\App\Contracts\TenantOwnerServiceInterface;
use Modules\Tenant\App\Contracts\TenantServiceInterface;
use Modules\Tenant\App\Models\ContractAdditionalRequest;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantContract;
use Modules\Tenant\App\Observers\ContractAdditionalRequestObserver;
use Modules\Tenant\App\Observers\TenantContractObserver;
use Modules\Tenant\App\Observers\TenantObserver;
use Modules\Tenant\App\Services\AdditionalRequestValidator;
use Modules\Tenant\App\Services\ContractValidationService;
use Modules\Tenant\App\Services\DynamicRequestValidator;
use Modules\Tenant\App\Services\TenantAdminService;
use Modules\Tenant\App\Services\TenantBranchService;
use Modules\Tenant\App\Services\TenantContractService;
use Modules\Tenant\App\Services\TenantOwnerService;
use Modules\Tenant\App\Services\TenantService;
use Nwidart\Modules\Traits\PathNamespace;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class TenantServiceProvider extends ServiceProvider
{
    use PathNamespace;

    protected string $name = 'Tenant';

    protected string $nameLower = 'tenant';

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
        $this->loadMigrationsFrom(module_path($this->name, 'database/migrations'));
        $this->registerObservers();

    }

    /**
     * Register the service provider.
     */
    public function register(): void
    {
        $this->app->register(EventServiceProvider::class);
        $this->app->register(RouteServiceProvider::class);
        $this->app->bind(TenantServiceInterface::class, TenantService::class);
        $this->app->bind(TenantAdminServiceInterface::class, TenantAdminService::class);
        $this->app->bind(TenantOwnerServiceInterface::class, TenantOwnerService::class);
        $this->app->bind(TenantBranchServiceInterface::class, TenantBranchService::class);
        $this->app->bind(TenantContractServiceInterface::class, TenantContractService::class);
        $this->app->singleton(ContractValidationService::class);
        $this->app->singleton(DynamicRequestValidator::class);
        $this->app->singleton(AdditionalRequestValidator::class);
    }

    protected function registerObservers(): void
    {
        Tenant::observe(TenantObserver::class);
        TenantContract::observe(TenantContractObserver::class);
        ContractAdditionalRequest::observe(ContractAdditionalRequestObserver::class);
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
        $langPath = resource_path('lang/modules/'.$this->nameLower);

        if (is_dir($langPath)) {
            $this->loadTranslationsFrom($langPath, $this->nameLower);
            $this->loadJsonTranslationsFrom($langPath);
        } else {
            $this->loadTranslationsFrom(module_path($this->name, 'lang'), $this->nameLower);
            $this->loadJsonTranslationsFrom(module_path($this->name, 'lang'));
        }
    }

    /**
     * Register config.
     */
    protected function registerConfig(): void
    {
        $configPath = module_path($this->name, config('modules.paths.generator.config.path'));

        if (is_dir($configPath)) {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($configPath));

            foreach ($iterator as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $config = str_replace($configPath.DIRECTORY_SEPARATOR, '', $file->getPathname());
                    $config_key = str_replace([DIRECTORY_SEPARATOR, '.php'], ['.', ''], $config);
                    $segments = explode('.', $this->nameLower.'.'.$config_key);

                    // Remove duplicated adjacent segments
                    $normalized = [];
                    foreach ($segments as $segment) {
                        if (end($normalized) !== $segment) {
                            $normalized[] = $segment;
                        }
                    }

                    $key = ($config === 'config.php') ? $this->nameLower : implode('.', $normalized);

                    $this->publishes([$file->getPathname() => config_path($config)], 'config');
                    $this->merge_config_from($file->getPathname(), $key);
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
        }
    }

    /**
     * Merge config from the given path recursively.
     */
    protected function merge_config_from(string $path, string $key): void
    {
        $existing = config($key, []);
        $module_config = require $path;

        config([$key => array_replace_recursive($existing, $module_config)]);
    }

    /**
     * Register views.
     */
    public function registerViews(): void
    {
        $viewPath = resource_path('views/modules/'.$this->nameLower);
        $sourcePath = module_path($this->name, 'resources/views');

        $this->publishes([$sourcePath => $viewPath], ['views', $this->nameLower.'-module-views']);

        $this->loadViewsFrom(array_merge($this->getPublishableViewPaths(), [$sourcePath]), $this->nameLower);

        Blade::componentNamespace(config('modules.namespace').'\\'.$this->name.'\\View\\Components', $this->nameLower);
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
            if (is_dir($path.'/modules/'.$this->nameLower)) {
                $paths[] = $path.'/modules/'.$this->nameLower;
            }
        }

        return $paths;
    }
}
