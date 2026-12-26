<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use Modules\TenantAdmin\App\Console\Commands\PruneTenantAdminExportJobsCommand;
use Modules\TenantAdmin\App\Contracts\TenantAdminExportJobRepositoryInterface;
use Modules\TenantAdmin\App\Contracts\TenantAdminInvitationRepositoryInterface;
use Modules\TenantAdmin\App\Contracts\TenantAdminInvitationServiceInterface;
use Modules\TenantAdmin\App\Contracts\TenantAdminRepositoryInterface;
use Modules\TenantAdmin\App\Contracts\TenantAdminServiceInterface;
use Modules\TenantAdmin\App\Contracts\TenantOtpRepositoryInterface;
use Modules\TenantAdmin\App\Contracts\TenantOwnershipTransferInterface;
use Modules\TenantAdmin\App\Contracts\TenantOwnershipTransferRepositoryInterface;
use Modules\TenantAdmin\App\Contracts\TenantPermissionRepositoryInterface;
use Modules\TenantAdmin\App\Contracts\TenantPermissionServiceInterface;
use Modules\TenantAdmin\App\Contracts\TenantRoleRepositoryInterface;
use Modules\TenantAdmin\App\Contracts\TenantRoleServiceInterface;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Observers\SubscriptionCapacityObserver;
use Modules\TenantAdmin\App\Repositories\TenantAdminExportJobRepository;
use Modules\TenantAdmin\App\Repositories\TenantAdminInvitationRepository;
use Modules\TenantAdmin\App\Repositories\TenantAdminRepository;
use Modules\TenantAdmin\App\Repositories\TenantOtpRepository;
use Modules\TenantAdmin\App\Repositories\TenantOwnershipTransferRepository;
use Modules\TenantAdmin\App\Repositories\TenantPermissionRepository;
use Modules\TenantAdmin\App\Repositories\TenantRoleRepository;
use Modules\TenantAdmin\App\Services\TenantAdminInvitationService;
use Modules\TenantAdmin\App\Services\TenantAdminService;
use Modules\TenantAdmin\App\Services\TenantOwnershipTransferService;
use Modules\TenantAdmin\App\Services\TenantPermissionService;
use Modules\TenantAdmin\App\Services\TenantRoleService;
use Nwidart\Modules\Traits\PathNamespace;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class TenantAdminServiceProvider extends ServiceProvider
{
    use PathNamespace;

    protected string $name = 'TenantAdmin';

    protected string $nameLower = 'tenantadmin';

    /**
     * Boot the application events.
     */
    public function boot(): void
    {
        TenantAdmin::observe(SubscriptionCapacityObserver::class);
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
        $this->app->bind(TenantAdminExportJobRepositoryInterface::class, TenantAdminExportJobRepository::class);
        $this->app->bind(TenantAdminInvitationRepositoryInterface::class, TenantAdminInvitationRepository::class);
        $this->app->bind(TenantAdminRepositoryInterface::class, TenantAdminRepository::class);
        $this->app->bind(TenantOtpRepositoryInterface::class, TenantOtpRepository::class);
        $this->app->bind(TenantOwnershipTransferRepositoryInterface::class, TenantOwnershipTransferRepository::class);
        $this->app->bind(TenantPermissionRepositoryInterface::class, TenantPermissionRepository::class);
        $this->app->bind(TenantRoleRepositoryInterface::class, TenantRoleRepository::class);
        $this->app->bind(TenantAdminServiceInterface::class, TenantAdminService::class);
        $this->app->bind(TenantOwnershipTransferInterface::class, TenantOwnershipTransferService::class);
        $this->app->bind(TenantAdminInvitationServiceInterface::class, TenantAdminInvitationService::class);
        $this->app->bind(TenantRoleServiceInterface::class, TenantRoleService::class);
        $this->app->bind(TenantPermissionServiceInterface::class, TenantPermissionService::class);

    }

    protected function registerObservers(): void
    {
        // TenantAdmin observers (none yet).
    }

    /**
     * Register commands in the format of Command::class
     */
    protected function registerCommands(): void
    {
        $this->commands([
            PruneTenantAdminExportJobsCommand::class,
        ]);
    }

    /**
     * Register command Schedules.
     */
    protected function registerCommandSchedules(): void
    {
        $this->app->booted(function () {
            $schedule = $this->app->make(Schedule::class);
            $schedule->command(PruneTenantAdminExportJobsCommand::class)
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

                    // Tenant-admin RBAC permission grouping configs.
                    if ($config === 'acl.php') {
                        $this->mergeConfigFrom(
                            module_path($this->name, 'config/acl.php'),
                            'acl'
                        );
                    }

                    if ($config === 'tenant_acl.php') {
                        $this->mergeConfigFrom(
                            module_path($this->name, 'config/tenant_acl.php'),
                            'tenant-acl'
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
