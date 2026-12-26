<?php

declare(strict_types=1);

namespace Modules\Settings\App\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use Modules\Core\App\Services\ReferenceDataCache;
use Modules\Settings\App\Console\BackfillTenantSettingsCommand;
use Modules\Settings\App\Contracts\FeatureFlagRepositoryInterface;
use Modules\Settings\App\Contracts\FeatureFlagServiceInterface;
use Modules\Settings\App\Contracts\FeaturePolicyRepositoryInterface;
use Modules\Settings\App\Contracts\FeaturePolicyServiceInterface;
use Modules\Settings\App\Contracts\FeatureReleaseOperationsInterface;
use Modules\Settings\App\Contracts\FeatureReleaseOperationsRepositoryInterface;
use Modules\Settings\App\Contracts\FeatureReleaseRepositoryInterface;
use Modules\Settings\App\Contracts\FeatureReleaseServiceInterface;
use Modules\Settings\App\Contracts\FeatureReleaseWorkflowInterface;
use Modules\Settings\App\Contracts\PlatformSettingRepositoryInterface;
use Modules\Settings\App\Contracts\PlatformSettingServiceInterface;
use Modules\Settings\App\Contracts\SettingRevisionReadInterface;
use Modules\Settings\App\Contracts\SettingRevisionRepositoryInterface;
use Modules\Settings\App\Contracts\StorefrontEarlyAccessInterface;
use Modules\Settings\App\Contracts\StorefrontEarlyAccessRepositoryInterface;
use Modules\Settings\App\Contracts\TenantSettingRepositoryInterface;
use Modules\Settings\App\Contracts\TenantSettingServiceInterface;
use Modules\Settings\App\Contracts\VendorTenantSettingServiceInterface;
use Modules\Settings\App\Jobs\AdvanceFeatureReleases;
use Modules\Settings\App\Models\PlatformSetting;
use Modules\Settings\App\Repositories\FeatureFlagRepository;
use Modules\Settings\App\Repositories\FeaturePolicyRepository;
use Modules\Settings\App\Repositories\FeatureReleaseOperationsRepository;
use Modules\Settings\App\Repositories\FeatureReleaseRepository;
use Modules\Settings\App\Repositories\PlatformSettingRepository;
use Modules\Settings\App\Repositories\SettingRevisionRepository;
use Modules\Settings\App\Repositories\StorefrontEarlyAccessRepository;
use Modules\Settings\App\Repositories\TenantSettingRepository;
use Modules\Settings\App\Services\FeatureFlagService;
use Modules\Settings\App\Services\FeaturePolicyService;
use Modules\Settings\App\Services\FeatureReleaseOperationsService;
use Modules\Settings\App\Services\FeatureReleaseService;
use Modules\Settings\App\Services\FeatureReleaseWorkflow;
use Modules\Settings\App\Services\PlatformSettingService;
use Modules\Settings\App\Services\SettingRevisions;
use Modules\Settings\App\Services\StorefrontEarlyAccessService;
use Modules\Settings\App\Services\TenantSettingService;
use Modules\Settings\App\Services\VendorTenantSettingService;
use Modules\Tenant\App\Models\TenantSetting;

/**
 * Replaces the nwidart scaffold provider, which registered nothing beyond the
 * child providers. Shape mirrors CoreServiceProvider (the nearest audited
 * sibling with a config registry to merge).
 */
class SettingsServiceProvider extends ServiceProvider
{
    protected string $moduleName = 'Settings';

    protected string $moduleNameLower = 'settings';

    public function boot(): void
    {
        $this->registerCommands();
        $this->registerTranslations();
        $this->registerConfig();
        $this->registerViews();
        $this->loadMigrationsFrom(module_path($this->moduleName, 'Database/migrations'));
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->call(fn () => $this->app->make(FeatureReleaseOperationsInterface::class)->recoverPendingNotices())
                ->name('feature-releases:recover-notices')->everyFiveMinutes()->onOneServer()->withoutOverlapping();
        });

        $cache = $this->app->make(ReferenceDataCache::class);
        $cache->observe(PlatformSetting::class, 'platform-settings');
        $cache->observe(TenantSetting::class, 'tenant-settings', static fn (TenantSetting $setting): int => (int) $setting->tenant_id);
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->job(new AdvanceFeatureReleases)->name('feature-releases:advance')
                ->everyMinute()->onOneServer()->withoutOverlapping();
        });
    }

    public function register(): void
    {
        $this->app->register(EventServiceProvider::class);
        $this->app->register(RouteServiceProvider::class);

        $this->registerServices();
    }

    /**
     * Bind every service interface to its implementation
     * (Constitution Principle II — controllers depend on contracts only).
     */
    protected function registerServices(): void
    {
        $this->app->bind(FeatureFlagRepositoryInterface::class, FeatureFlagRepository::class);
        $this->app->bind(FeatureReleaseOperationsRepositoryInterface::class, FeatureReleaseOperationsRepository::class);
        $this->app->bind(FeatureReleaseRepositoryInterface::class, FeatureReleaseRepository::class);
        $this->app->bind(SettingRevisionRepositoryInterface::class, SettingRevisionRepository::class);
        $this->app->bind(PlatformSettingRepositoryInterface::class, PlatformSettingRepository::class);
        $this->app->bind(StorefrontEarlyAccessRepositoryInterface::class, StorefrontEarlyAccessRepository::class);
        $this->app->bind(TenantSettingRepositoryInterface::class, TenantSettingRepository::class);
        $this->app->bind(PlatformSettingServiceInterface::class, PlatformSettingService::class);
        $this->app->bind(SettingRevisionReadInterface::class, SettingRevisions::class);
        $this->app->bind(TenantSettingServiceInterface::class, TenantSettingService::class);
        $this->app->bind(FeatureFlagServiceInterface::class, FeatureFlagService::class);
        $this->app->bind(FeatureReleaseServiceInterface::class, FeatureReleaseService::class);
        $this->app->bind(FeatureReleaseWorkflowInterface::class, FeatureReleaseWorkflow::class);
        $this->app->bind(FeaturePolicyRepositoryInterface::class, FeaturePolicyRepository::class);
        $this->app->bind(FeaturePolicyServiceInterface::class, FeaturePolicyService::class);
        $this->app->bind(FeatureReleaseOperationsInterface::class, FeatureReleaseOperationsService::class);
        $this->app->bind(StorefrontEarlyAccessInterface::class, StorefrontEarlyAccessService::class);
        $this->app->bind(VendorTenantSettingServiceInterface::class, VendorTenantSettingService::class);
    }

    protected function registerCommands(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                BackfillTenantSettingsCommand::class,
            ]);
        }
    }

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
     * Merge this module's config into the platform-wide keys.
     *
     * `settings_registry` is the typed key registry (REQ-032-001); the three
     * ACL trees feed the admin/tenant/vendor role editors, shipped from day
     * one rather than retrofitted (Constitution Principle IV).
     */
    protected function registerConfig(): void
    {
        $this->publishes([
            module_path($this->moduleName, 'config/config.php') => config_path($this->moduleNameLower.'.php'),
        ], 'config');

        $this->mergeConfigFrom(
            module_path($this->moduleName, 'config/config.php'),
            $this->moduleNameLower
        );
        $this->mergeConfigFrom(
            module_path($this->moduleName, 'config/settings_registry.php'),
            'settings_registry'
        );
        $this->mergeConfigFrom(
            module_path($this->moduleName, 'config/acl.php'),
            'acl'
        );
        $this->mergeConfigFrom(
            module_path($this->moduleName, 'config/tenant_acl.php'),
            'tenant_acl'
        );
        $this->mergeConfigFrom(
            module_path($this->moduleName, 'config/vendor_acl.php'),
            'vendor-acl'
        );
    }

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
     * @return array<int, string>
     */
    public function provides(): array
    {
        return [];
    }

    /**
     * @return array<int, string>
     */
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

    /**
     * Module config takes LOWER precedence than an already-present value, so a
     * published/app-level override wins and several modules can contribute to
     * the same shared key (`acl`, `tenant_acl`, `vendor-acl`) without one
     * clobbering another. Same override CoreServiceProvider uses.
     *
     * @param  string  $path
     * @param  string  $key
     */
    protected function mergeConfigFrom($path, $key): void
    {
        $config = $this->app->make('config');

        $config->set($key, array_merge(
            require $path,
            $config->get($key, [])
        ));
    }
}
