<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use Modules\VendorAdmin\App\Contracts\VendorAdminInviteRepositoryInterface;
use Modules\VendorAdmin\App\Contracts\VendorAdminInviteServiceInterface;
use Modules\VendorAdmin\App\Contracts\VendorAdminOtpRepositoryInterface;
use Modules\VendorAdmin\App\Contracts\VendorAdminRepositoryInterface;
use Modules\VendorAdmin\App\Contracts\VendorAdminServiceInterface;
use Modules\VendorAdmin\App\Contracts\VendorPermissionRepositoryInterface;
use Modules\VendorAdmin\App\Contracts\VendorPermissionServiceInterface;
use Modules\VendorAdmin\App\Contracts\VendorRoleRepositoryInterface;
use Modules\VendorAdmin\App\Contracts\VendorRoleServiceInterface;
use Modules\VendorAdmin\App\Contracts\VendorStaffExportJobRepositoryInterface;
use Modules\VendorAdmin\App\Contracts\VendorStaffExportServiceInterface;
use Modules\VendorAdmin\App\Repositories\VendorAdminInviteRepository;
use Modules\VendorAdmin\App\Repositories\VendorAdminOtpRepository;
use Modules\VendorAdmin\App\Repositories\VendorAdminRepository;
use Modules\VendorAdmin\App\Repositories\VendorPermissionRepository;
use Modules\VendorAdmin\App\Repositories\VendorRoleRepository;
use Modules\VendorAdmin\App\Repositories\VendorStaffExportJobRepository;
use Modules\VendorAdmin\App\Services\VendorAdminInviteService;
use Modules\VendorAdmin\App\Services\VendorAdminService;
use Modules\VendorAdmin\App\Services\VendorPermissionService;
use Modules\VendorAdmin\App\Services\VendorRoleService;
use Modules\VendorAdmin\App\Services\VendorStaffExportService;
use Nwidart\Modules\Traits\PathNamespace;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class VendorAdminServiceProvider extends ServiceProvider
{
    use PathNamespace;

    protected string $name = 'VendorAdmin';

    protected string $nameLower = 'vendoradmin';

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
        $this->loadMigrationsFrom(module_path($this->name, 'Database/migrations'));
        $this->registerObservers();
    }

    /**
     * Register the service provider.
     */
    public function register(): void
    {
        $this->app->register(EventServiceProvider::class);
        $this->app->register(RouteServiceProvider::class);
        $this->registerServices();
    }

    protected function registerServices(): void
    {
        $this->app->bind(VendorStaffExportServiceInterface::class, VendorStaffExportService::class);
        $this->app->bind(VendorStaffExportJobRepositoryInterface::class, VendorStaffExportJobRepository::class);
        $this->app->bind(VendorAdminInviteRepositoryInterface::class, VendorAdminInviteRepository::class);
        $this->app->bind(VendorAdminRepositoryInterface::class, VendorAdminRepository::class);
        $this->app->bind(VendorAdminOtpRepositoryInterface::class, VendorAdminOtpRepository::class);
        $this->app->bind(VendorPermissionRepositoryInterface::class, VendorPermissionRepository::class);
        $this->app->bind(VendorRoleRepositoryInterface::class, VendorRoleRepository::class);
        $this->app->bind(VendorAdminServiceInterface::class, VendorAdminService::class);
        $this->app->bind(VendorRoleServiceInterface::class, VendorRoleService::class);
        $this->app->bind(VendorPermissionServiceInterface::class, VendorPermissionService::class);
        $this->app->bind(VendorAdminInviteServiceInterface::class, VendorAdminInviteService::class);
    }

    protected function registerObservers(): void
    {
        // VendorAdmin observers (none yet).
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
        $this->app->booted(function (): void {
            $this->app->make(Schedule::class)
                ->call(fn () => $this->app->make(VendorStaffExportService::class)->prune())
                ->name('vendor-staff:prune-exports')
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

                    // Vendor-admin RBAC permission grouping configs.
                    if ($config === 'acl.php') {
                        $this->mergeConfigFrom(
                            module_path($this->name, 'config/acl.php'),
                            'acl'
                        );
                    }

                    if ($config === 'vendor_acl.php') {
                        $this->mergeConfigFrom(
                            module_path($this->name, 'config/vendor_acl.php'),
                            'vendor-acl'
                        );
                    }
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
