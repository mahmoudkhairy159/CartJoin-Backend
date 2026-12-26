<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Providers;

use App\Jobs\Tenancy\FanOutTenantsJob;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use Modules\Inventory\App\Contracts\CheckoutStockReadInterface;
use Modules\Inventory\App\Contracts\CheckoutStockReadRepositoryInterface;
use Modules\Inventory\App\Contracts\InventoryAdjustmentRepositoryInterface;
use Modules\Inventory\App\Contracts\InventoryAdjustmentServiceInterface;
use Modules\Inventory\App\Contracts\InventoryBalanceRepositoryInterface;
use Modules\Inventory\App\Contracts\InventoryBalanceServiceInterface;
use Modules\Inventory\App\Contracts\InventoryLocationRepositoryInterface;
use Modules\Inventory\App\Contracts\InventoryLocationServiceInterface;
use Modules\Inventory\App\Contracts\InventoryMovementRepositoryInterface;
use Modules\Inventory\App\Contracts\InventoryMovementServiceInterface;
use Modules\Inventory\App\Contracts\InventoryReservationRepositoryInterface;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Inventory\App\Contracts\InventoryTransferRepositoryInterface;
use Modules\Inventory\App\Contracts\InventoryTransferServiceInterface;
use Modules\Inventory\App\Contracts\InventoryVariantRepositoryInterface;
use Modules\Inventory\App\Contracts\InventoryVariantServiceInterface;
use Modules\Inventory\App\Jobs\ReleaseExpiredReservationsJob;
use Modules\Inventory\App\Repositories\CheckoutStockReadRepository;
use Modules\Inventory\App\Repositories\InventoryAdjustmentRepository;
use Modules\Inventory\App\Repositories\InventoryBalanceRepository;
use Modules\Inventory\App\Repositories\InventoryLocationRepository;
use Modules\Inventory\App\Repositories\InventoryMovementRepository;
use Modules\Inventory\App\Repositories\InventoryReservationRepository;
use Modules\Inventory\App\Repositories\InventoryTransferRepository;
use Modules\Inventory\App\Repositories\InventoryVariantRepository;
use Modules\Inventory\App\Services\CheckoutStockReadService;
use Modules\Inventory\App\Services\InventoryAdjustmentService;
use Modules\Inventory\App\Services\InventoryBalanceService;
use Modules\Inventory\App\Services\InventoryLocationService;
use Modules\Inventory\App\Services\InventoryMovementService;
use Modules\Inventory\App\Services\InventoryService;
use Modules\Inventory\App\Services\InventoryTransferService;
use Modules\Inventory\App\Services\InventoryVariantService;
use Nwidart\Modules\Traits\PathNamespace;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class InventoryServiceProvider extends ServiceProvider
{
    use PathNamespace;

    protected string $name = 'Inventory';

    protected string $nameLower = 'inventory';

    public function boot(): void
    {
        $this->registerCommands();
        $this->registerCommandSchedules();
        $this->registerTranslations();
        $this->registerConfig();
        $this->registerViews();
        $this->loadMigrationsFrom(module_path($this->name, 'Database/migrations'));
    }

    public function register(): void
    {
        $this->app->bind(InventoryTransferServiceInterface::class, InventoryTransferService::class);
        $this->app->register(RouteServiceProvider::class);
        $this->registerServices();
    }

    protected function registerServices(): void
    {
        $this->app->bind(CheckoutStockReadInterface::class, CheckoutStockReadService::class);
        $this->app->bind(CheckoutStockReadRepositoryInterface::class, CheckoutStockReadRepository::class);
        $this->app->bind(InventoryAdjustmentRepositoryInterface::class, InventoryAdjustmentRepository::class);
        $this->app->bind(InventoryAdjustmentServiceInterface::class, InventoryAdjustmentService::class);
        $this->app->bind(InventoryBalanceRepositoryInterface::class, InventoryBalanceRepository::class);
        $this->app->bind(InventoryBalanceServiceInterface::class, InventoryBalanceService::class);
        $this->app->bind(InventoryMovementRepositoryInterface::class, InventoryMovementRepository::class);
        $this->app->bind(InventoryMovementServiceInterface::class, InventoryMovementService::class);
        $this->app->bind(InventoryLocationServiceInterface::class, InventoryLocationService::class);
        $this->app->bind(InventoryLocationRepositoryInterface::class, InventoryLocationRepository::class);
        $this->app->bind(InventoryReservationRepositoryInterface::class, InventoryReservationRepository::class);
        $this->app->bind(InventoryTransferRepositoryInterface::class, InventoryTransferRepository::class);
        $this->app->bind(InventoryServiceInterface::class, InventoryService::class);
        $this->app->bind(InventoryVariantServiceInterface::class, InventoryVariantService::class);
        $this->app->bind(InventoryVariantRepositoryInterface::class, InventoryVariantRepository::class);
    }

    protected function registerCommands(): void {}

    protected function registerCommandSchedules(): void
    {
        $this->app->booted(function () {
            $schedule = $this->app->make(Schedule::class);
            $schedule->job(new FanOutTenantsJob(ReleaseExpiredReservationsJob::class))->everyMinute();
        });
    }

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

                    $normalized = [];
                    foreach ($segments as $segment) {
                        if (end($normalized) !== $segment) {
                            $normalized[] = $segment;
                        }
                    }

                    $key = ($config === 'config.php') ? $this->nameLower : implode('.', $normalized);

                    $this->publishes([$file->getPathname() => config_path($config)], 'config');
                    $this->merge_config_from($file->getPathname(), $key);

                    if ($config === 'acl.php') {
                        $this->mergeConfigFrom(module_path($this->name, 'config/acl.php'), 'acl');
                    }

                    if ($config === 'tenant_acl.php') {
                        $this->mergeConfigFrom(module_path($this->name, 'config/tenant_acl.php'), 'tenant-acl');
                    }

                    if ($config === 'vendor_acl.php') {
                        $this->mergeConfigFrom(module_path($this->name, 'config/vendor_acl.php'), 'vendor-acl');
                    }
                }
            }
        }
    }

    protected function merge_config_from(string $path, string $key): void
    {
        $existing = config($key, []);
        $module_config = require $path;
        config([$key => array_replace_recursive($existing, $module_config)]);
    }

    public function registerViews(): void
    {
        $viewPath = resource_path('views/modules/'.$this->nameLower);
        $sourcePath = module_path($this->name, 'resources/views');

        $this->publishes([$sourcePath => $viewPath], ['views', $this->nameLower.'-module-views']);
        $this->loadViewsFrom(array_merge($this->getPublishableViewPaths(), [$sourcePath]), $this->nameLower);

        Blade::componentNamespace(config('modules.namespace').'\\'.$this->name.'\\View\\Components', $this->nameLower);
    }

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
