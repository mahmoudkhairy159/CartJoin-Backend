<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use Modules\Tenant\App\Console\Commands\PruneTenantBranchExportJobsCommand;
use Modules\Tenant\App\Console\Commands\PruneTenantExportJobsCommand;
use Modules\Tenant\App\Contracts\BranchStaffAccessInterface;
use Modules\Tenant\App\Contracts\BranchStaffAccessRepositoryInterface;
use Modules\Tenant\App\Contracts\CommercePolicyInterface;
use Modules\Tenant\App\Contracts\CommercePolicyRepositoryInterface;
use Modules\Tenant\App\Contracts\MerchantLifecycleReadInterface;
use Modules\Tenant\App\Contracts\MerchantLifecycleRepositoryInterface;
use Modules\Tenant\App\Contracts\MerchantLifecycleWriteInterface;
use Modules\Tenant\App\Contracts\TenantBranchRepositoryInterface;
use Modules\Tenant\App\Contracts\TenantBranchServiceInterface;
use Modules\Tenant\App\Contracts\TenantDomainRepositoryInterface;
use Modules\Tenant\App\Contracts\TenantDomainServiceInterface;
use Modules\Tenant\App\Contracts\TenantExistenceReadInterface;
use Modules\Tenant\App\Contracts\TenantLifecycleServiceInterface;
use Modules\Tenant\App\Contracts\TenantRepositoryInterface;
use Modules\Tenant\App\Contracts\TenantServiceInterface;
use Modules\Tenant\App\Contracts\TenantSupportSessionInterface;
use Modules\Tenant\App\Contracts\TenantSupportSessionRepositoryInterface;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantSetting;
use Modules\Tenant\App\Observers\MerchantLifecycleObserver;
use Modules\Tenant\App\Observers\TenantObserver;
use Modules\Tenant\App\Observers\TenantSettingObserver;
use Modules\Tenant\App\Repositories\BranchStaffAccessRepository;
use Modules\Tenant\App\Repositories\CommercePolicyRepository;
use Modules\Tenant\App\Repositories\MerchantLifecycleRepository;
use Modules\Tenant\App\Repositories\TenantBranchRepository;
use Modules\Tenant\App\Repositories\TenantDomainRepository;
use Modules\Tenant\App\Repositories\TenantRepository;
use Modules\Tenant\App\Repositories\TenantSupportSessionRepository;
use Modules\Tenant\App\Services\BranchStaffAccess;
use Modules\Tenant\App\Services\CommercePolicy;
use Modules\Tenant\App\Services\MerchantLifecycleService;
use Modules\Tenant\App\Services\TenantBranchService;
use Modules\Tenant\App\Services\TenantDomainService;
use Modules\Tenant\App\Services\TenantExistenceRead;
use Modules\Tenant\App\Services\TenantLifecycleService;
use Modules\Tenant\App\Services\TenantService;
use Modules\Tenant\App\Services\TenantSupportSessionService;
use Modules\Tenant\App\Support\MerchantDeletionEvidenceBuffer;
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
        $this->loadMigrationsFrom(module_path($this->name, 'Database/migrations'));
        $this->registerObservers();

    }

    /**
     * Register the service provider.
     */
    public function register(): void
    {
        $this->app->bind(BranchStaffAccessRepositoryInterface::class, BranchStaffAccessRepository::class);
        $this->app->bind(CommercePolicyRepositoryInterface::class, CommercePolicyRepository::class);
        $this->app->bind(TenantBranchRepositoryInterface::class, TenantBranchRepository::class);
        $this->app->bind(TenantDomainRepositoryInterface::class, TenantDomainRepository::class);
        $this->app->bind(TenantRepositoryInterface::class, TenantRepository::class);
        $this->app->bind(TenantSupportSessionRepositoryInterface::class, TenantSupportSessionRepository::class);
        $this->app->register(EventServiceProvider::class);
        $this->app->register(RouteServiceProvider::class);
        $this->app->bind(TenantServiceInterface::class, TenantService::class);
        $this->app->bind(TenantLifecycleServiceInterface::class, TenantLifecycleService::class);
        $this->app->bind(TenantSupportSessionInterface::class, TenantSupportSessionService::class);
        $this->app->bind(MerchantLifecycleRepositoryInterface::class, MerchantLifecycleRepository::class);
        $this->app->bind(MerchantLifecycleReadInterface::class, MerchantLifecycleService::class);
        $this->app->bind(MerchantLifecycleWriteInterface::class, MerchantLifecycleService::class);
        $this->app->scoped(MerchantDeletionEvidenceBuffer::class);
        $this->app->bind(CommercePolicyInterface::class, CommercePolicy::class);
        $this->app->bind(BranchStaffAccessInterface::class, BranchStaffAccess::class);
        $this->app->bind(TenantBranchServiceInterface::class, TenantBranchService::class);
        $this->app->bind(TenantDomainServiceInterface::class, TenantDomainService::class);
        $this->app->bind(TenantExistenceReadInterface::class, TenantExistenceRead::class);

    }

    protected function registerObservers(): void
    {
        Tenant::observe(TenantObserver::class);
        TenantSetting::observe(TenantSettingObserver::class);
        Tenant::observe(MerchantLifecycleObserver::class);
        TenantSetting::observe(MerchantLifecycleObserver::class);
    }

    /**
     * Register commands in the format of Command::class
     */
    protected function registerCommands(): void
    {
        $this->commands([
            PruneTenantExportJobsCommand::class,
            PruneTenantBranchExportJobsCommand::class,
        ]);
    }

    /**
     * Register command Schedules.
     */
    protected function registerCommandSchedules(): void
    {
        // PERF-001: prune expired export/import-preview job artifacts hourly
        // for both Tenant and TenantBranch.
        $this->app->booted(function () {
            $schedule = $this->app->make(Schedule::class);
            $schedule->command(PruneTenantExportJobsCommand::class)
                ->hourly()
                ->onOneServer()
                ->withoutOverlapping();
            $schedule->command(PruneTenantBranchExportJobsCommand::class)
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
                }
            }

            // ACL catalogs are merged ONCE (not once per config file). These
            // feed the platform-wide permission catalogs read by
            // Admin::hasPermission() and the tenant-permission middleware.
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
