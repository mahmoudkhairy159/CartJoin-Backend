<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Providers;

use App\Jobs\Tenancy\FanOutTenantsJob;
use Illuminate\Console\Scheduling\Schedule;
use Modules\Core\App\Services\ReferenceDataCache;
use Modules\Storefront\App\Contracts\BannerMeasurementInterface;
use Modules\Storefront\App\Contracts\BannerMeasurementRepositoryInterface;
use Modules\Storefront\App\Contracts\DiscoveryRepositoryInterface;
use Modules\Storefront\App\Contracts\DiscoveryServiceInterface;
use Modules\Storefront\App\Contracts\ShoppingFunnelReadInterface;
use Modules\Storefront\App\Contracts\ShoppingFunnelRecorderInterface;
use Modules\Storefront\App\Contracts\ShoppingMeasurementRepositoryInterface;
use Modules\Storefront\App\Contracts\ShoppingMeasurementRequestContextInterface;
use Modules\Storefront\App\Contracts\ShoppingMeasurementServiceInterface;
use Modules\Storefront\App\Contracts\StockWatchRepositoryInterface;
use Modules\Storefront\App\Contracts\StockWatchServiceInterface;
use Modules\Storefront\App\Contracts\StorefrontCatalogRepositoryInterface;
use Modules\Storefront\App\Contracts\StorefrontCompositionServiceInterface;
use Modules\Storefront\App\Contracts\StorefrontDesignPublicationRepositoryInterface;
use Modules\Storefront\App\Contracts\StorefrontDesignRepositoryInterface;
use Modules\Storefront\App\Contracts\StorefrontDesignRevisionInterface;
use Modules\Storefront\App\Contracts\StorefrontDesignServiceInterface;
use Modules\Storefront\App\Contracts\StorefrontSettingsRepositoryInterface;
use Modules\Storefront\App\Contracts\StorefrontSettingsServiceInterface;
use Modules\Storefront\App\Jobs\CleanShoppingMeasurementFacts;
use Modules\Storefront\App\Jobs\NotifyRestockedBuyers;
use Modules\Storefront\App\Jobs\SweepDiscoveryIndex;
use Modules\Storefront\App\Models\StorefrontSettings;
use Modules\Storefront\App\Repositories\BannerMeasurementRepository;
use Modules\Storefront\App\Repositories\DiscoveryRepository;
use Modules\Storefront\App\Repositories\ShoppingMeasurementRepository;
use Modules\Storefront\App\Repositories\StockWatchRepository;
use Modules\Storefront\App\Repositories\StorefrontCatalogRepository;
use Modules\Storefront\App\Repositories\StorefrontDesignPublicationRepository;
use Modules\Storefront\App\Repositories\StorefrontDesignRepository;
use Modules\Storefront\App\Repositories\StorefrontSettingsRepository;
use Modules\Storefront\App\Services\BannerMeasurementService;
use Modules\Storefront\App\Services\DiscoveryService;
use Modules\Storefront\App\Services\ShoppingFunnelReadService;
use Modules\Storefront\App\Services\ShoppingFunnelRecorder;
use Modules\Storefront\App\Services\ShoppingMeasurementService;
use Modules\Storefront\App\Services\StockWatchService;
use Modules\Storefront\App\Services\StorefrontCompositionService;
use Modules\Storefront\App\Services\StorefrontDesignService;
use Modules\Storefront\App\Services\StorefrontSettingsService;
use Nwidart\Modules\Support\ModuleServiceProvider;

/**
 * Replaces the nwidart scaffold provider. Shape mirrors CoreServiceProvider /
 * SettingsServiceProvider (the nearest audited siblings with config to merge):
 * register configs (module lower precedence so several modules can contribute
 * to the shared `acl` / `tenant_acl` keys), bind the service interfaces, and
 * boot the route + event child providers.
 */
class StorefrontServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Storefront';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'storefront';

    /**
     * Provider classes to register.
     *
     * @var string[]
     */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    /**
     * Boot the module's services.
     */
    public function boot(): void
    {
        $this->app->make(ReferenceDataCache::class)->observe(
            StorefrontSettings::class,
            'storefront',
            static fn (StorefrontSettings $settings): int => (int) $settings->tenant_id,
        );

        $this->callAfterResolving(Schedule::class, static function ($schedule): void {
            $schedule->job(new CleanShoppingMeasurementFacts)->everyFiveMinutes()->withoutOverlapping();
            $schedule->job(new SweepDiscoveryIndex)->everyMinute()->withoutOverlapping();
            $schedule->job(new FanOutTenantsJob(NotifyRestockedBuyers::class))->everyFiveMinutes();
        });
        $this->registerTranslations();
        $this->registerConfig();
        $this->registerViews();
        $this->loadMigrationsFrom(module_path($this->name, 'Database/migrations'));
    }

    public function register(): void
    {
        foreach ($this->providers as $provider) {
            $this->app->register($provider);
        }

        $this->app->bind(StockWatchServiceInterface::class, StockWatchService::class);
        $this->registerServices();
    }

    /**
     * Bind every Contract -> implementation (Constitution Principle II).
     */
    protected function registerServices(): void
    {
        $this->app->bind(BannerMeasurementRepositoryInterface::class, BannerMeasurementRepository::class);
        $this->app->bind(ShoppingMeasurementRepositoryInterface::class, ShoppingMeasurementRepository::class);
        $this->app->bind(DiscoveryRepositoryInterface::class, DiscoveryRepository::class);
        $this->app->bind(StockWatchRepositoryInterface::class, StockWatchRepository::class);
        $this->app->bind(StorefrontCatalogRepositoryInterface::class, StorefrontCatalogRepository::class);
        $this->app->bind(StorefrontDesignPublicationRepositoryInterface::class, StorefrontDesignPublicationRepository::class);
        $this->app->bind(StorefrontDesignRepositoryInterface::class, StorefrontDesignRepository::class);
        $this->app->bind(StorefrontSettingsRepositoryInterface::class, StorefrontSettingsRepository::class);
        $this->app->bind(BannerMeasurementInterface::class, BannerMeasurementService::class);
        $this->app->bind(ShoppingMeasurementServiceInterface::class, ShoppingMeasurementService::class);
        $this->app->bind(ShoppingMeasurementRequestContextInterface::class, ShoppingMeasurementService::class);
        $this->app->bind(ShoppingFunnelRecorderInterface::class, ShoppingFunnelRecorder::class);
        $this->app->bind(ShoppingFunnelReadInterface::class, ShoppingFunnelReadService::class);
        $this->app->bind(DiscoveryServiceInterface::class, DiscoveryService::class);
        $this->app->bind(StorefrontDesignServiceInterface::class, StorefrontDesignService::class);
        $this->app->bind(StorefrontDesignRevisionInterface::class, StorefrontDesignRepository::class);
        $this->app->bind(
            StorefrontSettingsServiceInterface::class,
            StorefrontSettingsService::class,
        );

        $this->app->bind(
            StorefrontCompositionServiceInterface::class,
            StorefrontCompositionService::class,
        );
    }

    /**
     * Merge this module's config into the platform-wide keys. The ACL trees
     * feed the admin/tenant role editors (Constitution Principle IV).
     */
    protected function registerConfig(): void
    {
        $this->publishes([
            module_path($this->name, 'config/config.php') => config_path($this->nameLower.'.php'),
        ], 'config');

        $this->mergeConfigFrom(
            module_path($this->name, 'config/config.php'),
            $this->nameLower
        );
        $this->mergeConfigFrom(
            module_path($this->name, 'config/acl.php'),
            'acl'
        );
        $this->mergeConfigFrom(
            module_path($this->name, 'config/tenant_acl.php'),
            'tenant_acl'
        );
        $this->mergeConfigFrom(module_path($this->name, 'config/vendor_acl.php'), 'vendor-acl');
    }

    public function registerTranslations(): void
    {
        $langPath = resource_path('lang/modules/'.$this->nameLower);

        if (is_dir($langPath)) {
            $this->loadTranslationsFrom($langPath, $this->nameLower);
        } else {
            $this->loadTranslationsFrom(module_path($this->name, 'lang'), $this->nameLower);
        }
    }

    public function registerViews(): void
    {
        $viewPath = resource_path('views/modules/'.$this->nameLower);
        $sourcePath = module_path($this->name, 'resources/views');

        $this->publishes([$sourcePath => $viewPath], ['views', $this->nameLower.'-module-views']);

        $this->loadViewsFrom(array_merge($this->getPublishableViewPaths(), [$sourcePath]), $this->nameLower);
    }

    /**
     * @return array<int, string>
     */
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

    /**
     * Module config takes LOWER precedence than an already-present value, so a
     * published/app-level override wins and several modules can contribute to
     * the same shared key (`acl`, `tenant_acl`) without one clobbering another.
     * Same override CoreServiceProvider / SettingsServiceProvider use.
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
