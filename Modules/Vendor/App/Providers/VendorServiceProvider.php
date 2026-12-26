<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Tenant\App\Events\MerchantScopeDeleted;
use Modules\Tenant\App\Events\MerchantScopeDeleting;
use Modules\Vendor\App\Console\Commands\PruneVendorExportJobsCommand;
use Modules\Vendor\App\Contracts\MerchantWorkspaceLifecycleReadInterface;
use Modules\Vendor\App\Contracts\MerchantWorkspaceLifecycleRepositoryInterface;
use Modules\Vendor\App\Contracts\SellerApplicationRepositoryInterface;
use Modules\Vendor\App\Contracts\SellerApplicationsInterface;
use Modules\Vendor\App\Contracts\SellerPlacementRepositoryInterface;
use Modules\Vendor\App\Contracts\SellerPlacementsInterface;
use Modules\Vendor\App\Contracts\TenantVendorRepositoryInterface;
use Modules\Vendor\App\Contracts\TenantVendorServiceInterface;
use Modules\Vendor\App\Contracts\VendorAddressRepositoryInterface;
use Modules\Vendor\App\Contracts\VendorAddressServiceInterface;
use Modules\Vendor\App\Contracts\VendorDocumentRepositoryInterface;
use Modules\Vendor\App\Contracts\VendorDocumentServiceInterface;
use Modules\Vendor\App\Contracts\VendorFulfillmentInterface;
use Modules\Vendor\App\Contracts\VendorFulfillmentRepositoryInterface;
use Modules\Vendor\App\Contracts\VendorPayoutAccountRepositoryInterface;
use Modules\Vendor\App\Contracts\VendorPayoutAccountServiceInterface;
use Modules\Vendor\App\Contracts\VendorRepositoryInterface;
use Modules\Vendor\App\Contracts\VendorServiceInterface;
use Modules\Vendor\App\Contracts\VendorWorkspaceReadInterface;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Modules\Vendor\App\Observers\MerchantWorkspaceLifecycleObserver;
use Modules\Vendor\App\Observers\VendorLifecycleObserver;
use Modules\Vendor\App\Repositories\MerchantWorkspaceLifecycleRepository;
use Modules\Vendor\App\Repositories\SellerApplicationRepository;
use Modules\Vendor\App\Repositories\SellerPlacementRepository;
use Modules\Vendor\App\Repositories\TenantVendorRepository;
use Modules\Vendor\App\Repositories\VendorAddressRepository;
use Modules\Vendor\App\Repositories\VendorDocumentRepository;
use Modules\Vendor\App\Repositories\VendorFulfillmentRepository;
use Modules\Vendor\App\Repositories\VendorPayoutAccountRepository;
use Modules\Vendor\App\Repositories\VendorRepository;
use Modules\Vendor\App\Services\MerchantWorkspaceLifecycleService;
use Modules\Vendor\App\Services\SellerApplications;
use Modules\Vendor\App\Services\SellerPlacements;
use Modules\Vendor\App\Services\TenantVendorService;
use Modules\Vendor\App\Services\VendorAddressService;
use Modules\Vendor\App\Services\VendorDocumentService;
use Modules\Vendor\App\Services\VendorFulfillment;
use Modules\Vendor\App\Services\VendorPayoutAccountService;
use Modules\Vendor\App\Services\VendorService;
use Modules\Vendor\App\Services\VendorWorkspaceRead;
use Modules\Vendor\App\Support\MerchantWorkspaceDeletionBuffer;
use Nwidart\Modules\Traits\PathNamespace;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class VendorServiceProvider extends ServiceProvider
{
    use PathNamespace;

    protected string $name = 'Vendor';

    protected string $nameLower = 'vendor';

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
        $this->app->bind(TenantVendorRepositoryInterface::class, TenantVendorRepository::class);
        $this->app->bind(VendorAddressRepositoryInterface::class, VendorAddressRepository::class);
        $this->app->bind(VendorDocumentRepositoryInterface::class, VendorDocumentRepository::class);
        $this->app->bind(VendorPayoutAccountRepositoryInterface::class, VendorPayoutAccountRepository::class);
        $this->app->bind(VendorRepositoryInterface::class, VendorRepository::class);
        $this->app->scoped(MerchantWorkspaceDeletionBuffer::class);
        $this->app->bind(MerchantWorkspaceLifecycleRepositoryInterface::class, MerchantWorkspaceLifecycleRepository::class);
        $this->app->bind(MerchantWorkspaceLifecycleReadInterface::class, MerchantWorkspaceLifecycleService::class);
        $this->app->bind(SellerApplicationRepositoryInterface::class, SellerApplicationRepository::class);
        $this->app->bind(SellerApplicationsInterface::class, SellerApplications::class);
        $this->app->bind(SellerPlacementRepositoryInterface::class, SellerPlacementRepository::class);
        $this->app->bind(SellerPlacementsInterface::class, SellerPlacements::class);
        $this->app->bind(VendorFulfillmentInterface::class, VendorFulfillment::class);
        $this->app->bind(VendorFulfillmentRepositoryInterface::class, VendorFulfillmentRepository::class);
        $this->app->bind(VendorServiceInterface::class, VendorService::class);
        $this->app->bind(TenantVendorServiceInterface::class, TenantVendorService::class);
        $this->app->bind(VendorAddressServiceInterface::class, VendorAddressService::class);
        $this->app->bind(VendorDocumentServiceInterface::class, VendorDocumentService::class);
        $this->app->bind(VendorPayoutAccountServiceInterface::class, VendorPayoutAccountService::class);
        $this->app->bind(VendorWorkspaceReadInterface::class, VendorWorkspaceRead::class);
    }

    protected function registerObservers(): void
    {
        TenantVendor::observe(MerchantWorkspaceLifecycleObserver::class);
        Vendor::observe(VendorLifecycleObserver::class);
        Event::listen(MerchantScopeDeleting::class,
            fn ($event) => app(MerchantWorkspaceLifecycleRepositoryInterface::class)
                ->deletingTenant($event->tenantId, $event->observedAt));
        Event::listen(MerchantScopeDeleted::class,
            fn ($event) => app(MerchantWorkspaceLifecycleRepositoryInterface::class)
                ->deletedTenant($event->tenantId, $event->observedAt));
    }

    /**
     * Register commands in the format of Command::class
     */
    protected function registerCommands(): void
    {
        $this->commands([
            PruneVendorExportJobsCommand::class,
        ]);
    }

    /**
     * Register command Schedules.
     */
    protected function registerCommandSchedules(): void
    {
        $this->app->booted(function () {
            $schedule = $this->app->make(Schedule::class);
            $schedule->command(PruneVendorExportJobsCommand::class)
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

                    // RBAC permission catalogs: merge each into its global
                    // registry key so the role editors can discover + grant
                    // every permission key this module's controllers gate on
                    // (Constitution Principle IV). One merge per file â€” the
                    // redundant multi-merge loop bug fixed in sibling audits
                    // is intentionally avoided here.
                    if ($config === 'acl.php') {
                        $this->mergeConfigFrom(
                            module_path($this->name, 'config/acl.php'),
                            'acl'
                        );
                    } elseif ($config === 'tenant_acl.php') {
                        $this->mergeConfigFrom(
                            module_path($this->name, 'config/tenant_acl.php'),
                            'tenant-acl'
                        );
                    } elseif ($config === 'vendor_acl.php') {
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
