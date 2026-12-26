<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use Modules\FlashSale\App\Contracts\FlashSaleAllocationRepositoryInterface;
use Modules\FlashSale\App\Contracts\FlashSaleMarketplaceRepositoryInterface;
use Modules\FlashSale\App\Contracts\FlashSalePriceResolverInterface;
use Modules\FlashSale\App\Contracts\FlashSaleProductRepositoryInterface;
use Modules\FlashSale\App\Contracts\FlashSaleProductServiceInterface;
use Modules\FlashSale\App\Contracts\FlashSaleReminderRepositoryInterface;
use Modules\FlashSale\App\Contracts\FlashSaleRepositoryInterface;
use Modules\FlashSale\App\Contracts\FlashSaleServiceInterface;
use Modules\FlashSale\App\Contracts\FlashSaleStorefrontInterface;
use Modules\FlashSale\App\Jobs\DispatchDueFlashSaleTransitions;
use Modules\FlashSale\App\Repositories\FlashSaleAllocationRepository;
use Modules\FlashSale\App\Repositories\FlashSaleMarketplaceRepository;
use Modules\FlashSale\App\Repositories\FlashSaleProductRepository;
use Modules\FlashSale\App\Repositories\FlashSaleReminderRepository;
use Modules\FlashSale\App\Repositories\FlashSaleRepository;
use Modules\FlashSale\App\Services\FlashSalePriceResolver;
use Modules\FlashSale\App\Services\FlashSaleProductService;
use Modules\FlashSale\App\Services\FlashSaleService;
use Modules\FlashSale\App\Services\FlashSaleStorefrontService;
use Nwidart\Modules\Traits\PathNamespace;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class FlashSaleServiceProvider extends ServiceProvider
{
    use PathNamespace;

    protected string $name = 'FlashSale';

    protected string $nameLower = 'flashsale';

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
        $this->app->register(EventServiceProvider::class);
        $this->app->register(RouteServiceProvider::class);
        $this->registerServices();
    }

    protected function registerServices(): void
    {
        $this->app->bind(FlashSaleAllocationRepositoryInterface::class, FlashSaleAllocationRepository::class);
        $this->app->bind(FlashSaleRepositoryInterface::class, FlashSaleRepository::class);
        $this->app->bind(FlashSaleMarketplaceRepositoryInterface::class, FlashSaleMarketplaceRepository::class);
        $this->app->bind(FlashSaleProductRepositoryInterface::class, FlashSaleProductRepository::class);
        $this->app->bind(FlashSaleReminderRepositoryInterface::class, FlashSaleReminderRepository::class);
        $this->app->bind(FlashSaleServiceInterface::class, FlashSaleService::class);
        $this->app->bind(FlashSaleProductServiceInterface::class, FlashSaleProductService::class);
        $this->app->bind(FlashSalePriceResolverInterface::class, FlashSalePriceResolver::class);
        $this->app->bind(FlashSaleStorefrontInterface::class, FlashSaleStorefrontService::class);
    }

    protected function registerCommands(): void {}

    protected function registerCommandSchedules(): void
    {
        $this->app->booted(function () {
            $schedule = $this->app->make(Schedule::class);
            $schedule->job(new DispatchDueFlashSaleTransitions)
                ->name('flash-sales:record-transitions')->everyMinute()->onOneServer()->withoutOverlapping();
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
