<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use Modules\OrderReturn\App\Contracts\ReturnPickupWorkReadInterface;
use Modules\Order\App\Contracts\CarrierBookingHoldInterface;
use Modules\Payment\App\Contracts\CodCollectionEvidenceInterface;
use Modules\ShippingProvider\App\Carriers\BostaClient;
use Modules\ShippingProvider\App\Carriers\ManualCarrier;
use Modules\ShippingProvider\App\Carriers\TestCarrier;
use Modules\ShippingProvider\App\Contracts\BostaBookingRepositoryInterface;
use Modules\ShippingProvider\App\Contracts\BostaBookingServiceInterface;
use Modules\ShippingProvider\App\Contracts\BostaCollectionRepositoryInterface;
use Modules\ShippingProvider\App\Contracts\BostaRemittanceRepositoryInterface;
use Modules\ShippingProvider\App\Contracts\BostaRemittanceServiceInterface;
use Modules\ShippingProvider\App\Contracts\BostaReturnPickupRepositoryInterface;
use Modules\ShippingProvider\App\Contracts\BostaReturnPickupServiceInterface;
use Modules\ShippingProvider\App\Contracts\BostaStatementRepositoryInterface;
use Modules\ShippingProvider\App\Contracts\BostaStatementServiceInterface;
use Modules\ShippingProvider\App\Contracts\BostaTransportInterface;
use Modules\ShippingProvider\App\Contracts\CarrierInterface;
use Modules\ShippingProvider\App\Contracts\DhlTrackingRepositoryInterface;
use Modules\ShippingProvider\App\Contracts\DhlTrackingServiceInterface;
use Modules\ShippingProvider\App\Contracts\ProviderRateQuoteRepositoryInterface;
use Modules\ShippingProvider\App\Contracts\ProviderRateQuoteServiceInterface;
use Modules\ShippingProvider\App\Contracts\ShipmentLabelRepositoryInterface;
use Modules\ShippingProvider\App\Contracts\ShipmentLabelServiceInterface;
use Modules\ShippingProvider\App\Contracts\ShipmentTrackingServiceInterface;
use Modules\ShippingProvider\App\Contracts\ShippingProviderRepositoryInterface;
use Modules\ShippingProvider\App\Contracts\ShippingProviderServiceInterface;
use Modules\ShippingProvider\App\Contracts\ShippingWebhookRepositoryInterface;
use Modules\ShippingProvider\App\Contracts\ShippingWebhookServiceInterface;
use Modules\ShippingProvider\App\Contracts\TenantShippingProviderRepositoryInterface;
use Modules\ShippingProvider\App\Contracts\TestCarrierRepositoryInterface;
use Modules\ShippingProvider\App\Repositories\BostaBookingRepository;
use Modules\ShippingProvider\App\Repositories\BostaCollectionRepository;
use Modules\ShippingProvider\App\Repositories\BostaRemittanceRepository;
use Modules\ShippingProvider\App\Repositories\BostaReturnPickupRepository;
use Modules\ShippingProvider\App\Repositories\BostaStatementRepository;
use Modules\ShippingProvider\App\Repositories\CarrierBookingEvidenceRepository;
use Modules\ShippingProvider\App\Repositories\DhlTrackingRepository;
use Modules\ShippingProvider\App\Repositories\ProviderRateQuoteRepository;
use Modules\ShippingProvider\App\Repositories\ShipmentLabelRepository;
use Modules\ShippingProvider\App\Repositories\ShippingProviderRepository;
use Modules\ShippingProvider\App\Repositories\ShippingWebhookRepository;
use Modules\ShippingProvider\App\Repositories\TenantShippingProviderRepository;
use Modules\ShippingProvider\App\Repositories\TestCarrierRepository;
use Modules\ShippingProvider\App\Services\BostaBookingService;
use Modules\ShippingProvider\App\Services\BostaCodCollectionEvidence;
use Modules\ShippingProvider\App\Services\BostaRemittanceService;
use Modules\ShippingProvider\App\Services\BostaReturnPickupService;
use Modules\ShippingProvider\App\Services\BostaStatementService;
use Modules\ShippingProvider\App\Services\DhlTrackingService;
use Modules\ShippingProvider\App\Services\ProviderRateQuoteService;
use Modules\ShippingProvider\App\Services\ShipmentLabelService;
use Modules\ShippingProvider\App\Services\ShipmentTrackingService;
use Modules\ShippingProvider\App\Services\ShippingProviderService;
use Modules\ShippingProvider\App\Services\ShippingWebhookService;
use Modules\Shipping\App\Contracts\CarrierBookingEvidenceInterface;
use Modules\Shipping\App\Contracts\CarrierBookingProvenanceInterface;
use Modules\Shipping\App\Contracts\CarrierLiveBookingReadInterface;
use Nwidart\Modules\Traits\PathNamespace;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class ShippingProviderServiceProvider extends ServiceProvider
{
    use PathNamespace;

    protected string $name = 'ShippingProvider';

    protected string $nameLower = 'shippingprovider';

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

    /**
     * Bind every service interface to its implementation, plus the carrier
     * driver registry. The ManualCarrier is the default CarrierInterface
     * binding AND a named "carrier.manual" binding; future live drivers
     * register additional named bindings ("carrier.dhl", "carrier.aramex").
     */
    protected function registerServices(): void
    {
        $this->app->bind(BostaCollectionRepositoryInterface::class, BostaCollectionRepository::class);
        $this->app->bind(BostaRemittanceRepositoryInterface::class, BostaRemittanceRepository::class);
        $this->app->bind(BostaBookingRepositoryInterface::class, BostaBookingRepository::class);
        $this->app->bind(BostaReturnPickupRepositoryInterface::class, BostaReturnPickupRepository::class);
        $this->app->bind(DhlTrackingRepositoryInterface::class, DhlTrackingRepository::class);
        $this->app->bind(ShippingWebhookRepositoryInterface::class, ShippingWebhookRepository::class);
        $this->app->bind(TestCarrierRepositoryInterface::class, TestCarrierRepository::class);
        $this->app->bind(BostaRemittanceServiceInterface::class, BostaRemittanceService::class);
        $this->app->bind(BostaStatementRepositoryInterface::class, BostaStatementRepository::class);
        $this->app->bind(BostaStatementServiceInterface::class, BostaStatementService::class);
        $this->app->bind(BostaTransportInterface::class, BostaClient::class);
        $this->app->bind(BostaReturnPickupServiceInterface::class, BostaReturnPickupService::class);
        $this->app->bind(DhlTrackingServiceInterface::class, DhlTrackingService::class);
        $this->app->bind(ReturnPickupWorkReadInterface::class, BostaReturnPickupRepository::class);
        $this->app->bind(CarrierBookingProvenanceInterface::class, CarrierBookingEvidenceRepository::class);
        $this->app->bind(CarrierBookingEvidenceInterface::class,
            CarrierBookingEvidenceRepository::class);
        $this->app->bind(CarrierLiveBookingReadInterface::class, CarrierBookingEvidenceRepository::class);
        $this->app->bind(CarrierBookingHoldInterface::class, CarrierBookingEvidenceRepository::class);
        $this->app->bind(ProviderRateQuoteRepositoryInterface::class, ProviderRateQuoteRepository::class);
        $this->app->bind(ShipmentLabelRepositoryInterface::class, ShipmentLabelRepository::class);
        $this->app->bind(ShippingProviderRepositoryInterface::class, ShippingProviderRepository::class);
        $this->app->bind(TenantShippingProviderRepositoryInterface::class, TenantShippingProviderRepository::class);
        $this->app->bind(ShippingProviderServiceInterface::class, ShippingProviderService::class);
        $this->app->bind(ProviderRateQuoteServiceInterface::class, ProviderRateQuoteService::class);
        $this->app->bind(ShipmentLabelServiceInterface::class, ShipmentLabelService::class);
        $this->app->bind(ShipmentTrackingServiceInterface::class, ShipmentTrackingService::class);
        $this->app->bind(ShippingWebhookServiceInterface::class, ShippingWebhookService::class);
        $this->app->bind(BostaBookingServiceInterface::class, BostaBookingService::class);
        $this->app->bind(CodCollectionEvidenceInterface::class, BostaCodCollectionEvidence::class);

        $this->app->bind(CarrierInterface::class, ManualCarrier::class);
        $this->app->bind('carrier.manual', ManualCarrier::class);
        $this->app->bind('carrier.test', TestCarrier::class);
    }

    protected function registerCommands(): void {}

    protected function registerCommandSchedules(): void
    {
        $this->app->booted(function (): void {
            $this->app->make(Schedule::class)->call(fn () => $this->app->make(BostaBookingServiceInterface::class)->reconcile())
                ->name('shipping:bosta-reconcile')->everyFiveMinutes()->withoutOverlapping();
            $this->app->make(Schedule::class)->call(fn () => $this->app->make(BostaReturnPickupServiceInterface::class)->reconcile())
                ->name('shipping:bosta-return-reconcile')->everyFiveMinutes()->withoutOverlapping();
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
