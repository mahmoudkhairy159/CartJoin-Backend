<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Providers;

use App\Jobs\Tenancy\FanOutTenantsJob;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use Modules\Area\App\Models\City;
use Modules\Area\App\Models\Country;
use Modules\Area\App\Models\State;
use Modules\Cart\App\Contracts\ShippingEstimatorInterface;
use Modules\Order\App\Contracts\OrderAddressShippingEligibilityInterface;
use Modules\Order\App\Contracts\OrderAmendmentShippingReadInterface;
use Modules\Order\App\Contracts\PhysicalHandoffReadInterface;
use Modules\Shipping\App\Console\InspectShippingOwnership;
use Modules\Shipping\App\Contracts\CarrierDeliveryExceptionInterface;
use Modules\Shipping\App\Contracts\CarrierObservationInterface;
use Modules\Shipping\App\Contracts\DeliveredOrderLinesInterface;
use Modules\Shipping\App\Contracts\FulfillmentAssessmentRepositoryInterface;
use Modules\Shipping\App\Contracts\FulfillmentAssessmentServiceInterface;
use Modules\Shipping\App\Contracts\FulfillmentEvidenceEvaluatorInterface;
use Modules\Shipping\App\Contracts\FulfillmentProjectionInterface;
use Modules\Shipping\App\Contracts\FulfillmentProjectionRepositoryInterface;
use Modules\Shipping\App\Contracts\HistoricalDispatchReadInterface;
use Modules\Shipping\App\Contracts\HistoricalDispatchRepositoryInterface;
use Modules\Shipping\App\Contracts\PackingManifestRepositoryInterface;
use Modules\Shipping\App\Contracts\PackingManifestServiceInterface;
use Modules\Shipping\App\Contracts\ShipmentDeliveryExceptionRepositoryInterface;
use Modules\Shipping\App\Contracts\ShipmentEventRepositoryInterface;
use Modules\Shipping\App\Contracts\ShipmentEvidenceRepositoryInterface;
use Modules\Shipping\App\Contracts\ShipmentRepositoryInterface;
use Modules\Shipping\App\Contracts\ShipmentServiceInterface;
use Modules\Shipping\App\Contracts\ShippingCalculatorServiceInterface;
use Modules\Shipping\App\Contracts\ShippingMethodRepositoryInterface;
use Modules\Shipping\App\Contracts\ShippingMethodServiceInterface;
use Modules\Shipping\App\Contracts\ShippingRateRepositoryInterface;
use Modules\Shipping\App\Contracts\ShippingRateServiceInterface;
use Modules\Shipping\App\Contracts\ShippingZoneRepositoryInterface;
use Modules\Shipping\App\Contracts\ShippingZoneServiceInterface;
use Modules\Shipping\App\Jobs\QueueShipmentExceptionNotices;
use Modules\Shipping\App\Jobs\ReconcileWholeOrderFulfillment;
use Modules\Shipping\App\Repositories\FulfillmentAssessmentRepository;
use Modules\Shipping\App\Repositories\FulfillmentProjectionRepository;
use Modules\Shipping\App\Repositories\HistoricalDispatchRepository;
use Modules\Shipping\App\Repositories\PackingManifestRepository;
use Modules\Shipping\App\Repositories\PhysicalHandoffRepository;
use Modules\Shipping\App\Repositories\ShipmentDeliveryExceptionRepository;
use Modules\Shipping\App\Repositories\ShipmentEventRepository;
use Modules\Shipping\App\Repositories\ShipmentEvidenceRepository;
use Modules\Shipping\App\Repositories\ShipmentRepository;
use Modules\Shipping\App\Repositories\ShippingMethodRepository;
use Modules\Shipping\App\Repositories\ShippingRateRepository;
use Modules\Shipping\App\Repositories\ShippingZoneRepository;
use Modules\Shipping\App\Services\FulfillmentAssessmentService;
use Modules\Shipping\App\Services\FulfillmentEvidenceEvaluator;
use Modules\Shipping\App\Services\FulfillmentProjectionService;
use Modules\Shipping\App\Services\HistoricalDispatchReadService;
use Modules\Shipping\App\Services\OrderAmendmentShippingReadService;
use Modules\Shipping\App\Services\PackingManifestService;
use Modules\Shipping\App\Services\ShipmentDeliveryExceptionService;
use Modules\Shipping\App\Services\ShipmentEvidenceService;
use Modules\Shipping\App\Services\ShipmentService;
use Modules\Shipping\App\Services\ShippingCalculatorService;
use Modules\Shipping\App\Services\ShippingMethodService;
use Modules\Shipping\App\Services\ShippingRateService;
use Modules\Shipping\App\Services\ShippingZoneService;
use Nwidart\Modules\Traits\PathNamespace;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class ShippingServiceProvider extends ServiceProvider
{
    use PathNamespace;

    protected string $name = 'Shipping';

    protected string $nameLower = 'shipping';

    public function boot(): void
    {
        $this->registerMorphMap();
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
     * Bind the module's service contracts + the Cart ShippingEstimator
     * lazy port (so cart-time estimates resolve end-to-end).
     */
    protected function registerServices(): void
    {
        $this->app->bind(ShipmentDeliveryExceptionRepositoryInterface::class, ShipmentDeliveryExceptionRepository::class);
        $this->app->bind(ShipmentRepositoryInterface::class, ShipmentRepository::class);
        $this->app->bind(ShipmentEventRepositoryInterface::class, ShipmentEventRepository::class);
        $this->app->bind(ShippingZoneRepositoryInterface::class, ShippingZoneRepository::class);
        $this->app->bind(ShippingMethodRepositoryInterface::class, ShippingMethodRepository::class);
        $this->app->bind(ShippingRateRepositoryInterface::class, ShippingRateRepository::class);
        $this->app->bind(HistoricalDispatchRepositoryInterface::class,
            HistoricalDispatchRepository::class);
        $this->app->bind(HistoricalDispatchReadInterface::class,
            HistoricalDispatchReadService::class);
        $this->app->bind(PhysicalHandoffReadInterface::class, PhysicalHandoffRepository::class);
        $this->app->bind(OrderAmendmentShippingReadInterface::class, OrderAmendmentShippingReadService::class);
        $this->app->bind(FulfillmentProjectionInterface::class,
            FulfillmentProjectionService::class);
        $this->app->bind(FulfillmentProjectionRepositoryInterface::class,
            FulfillmentProjectionRepository::class);
        $this->app->bind(FulfillmentAssessmentServiceInterface::class,
            FulfillmentAssessmentService::class);
        $this->app->bind(DeliveredOrderLinesInterface::class, FulfillmentAssessmentService::class);
        $this->app->bind(FulfillmentAssessmentRepositoryInterface::class,
            FulfillmentAssessmentRepository::class);
        $this->app->bind(FulfillmentEvidenceEvaluatorInterface::class,
            FulfillmentEvidenceEvaluator::class);
        $this->app->bind(ShipmentEvidenceRepositoryInterface::class, ShipmentEvidenceRepository::class);
        $this->app->bind(CarrierObservationInterface::class, ShipmentEvidenceService::class);
        $this->app->bind(CarrierDeliveryExceptionInterface::class, ShipmentDeliveryExceptionService::class);
        $this->app->bind(PackingManifestRepositoryInterface::class,
            PackingManifestRepository::class);
        $this->app->bind(PackingManifestServiceInterface::class,
            PackingManifestService::class);
        $this->app->bind(ShippingZoneServiceInterface::class, ShippingZoneService::class);
        $this->app->bind(ShippingMethodServiceInterface::class, ShippingMethodService::class);
        $this->app->bind(ShippingRateServiceInterface::class, ShippingRateService::class);
        $this->app->bind(ShipmentServiceInterface::class, ShipmentService::class);
        $this->app->bind(ShippingCalculatorServiceInterface::class, ShippingCalculatorService::class);
        $this->app->bind(OrderAddressShippingEligibilityInterface::class, ShippingCalculatorService::class);

        // Cart estimator binding — closes the cart→shipping loop. Disable
        // via SHIPPING_BIND_CART_ESTIMATOR=false to fall back to Cart's
        // "shipping-unavailable" behavior. The interface lives in the Cart
        // module which is always enabled alongside Shipping; the guard is on
        // the config flag only (class_exists is unreliable here because the
        // module autoloader resolves the interface at request time, not
        // during provider registration).
        if (config('shipping.bind_cart_estimator', true)) {
            $this->app->bind(ShippingEstimatorInterface::class, ShippingCalculatorService::class);
        }
    }

    /**
     * Register the polymorphic aliases used by shipping_zone_regions.
     * Additive (morphMap, not enforceMorphMap) so we don't lock the app.
     */
    protected function registerMorphMap(): void
    {
        Relation::morphMap([
            'country' => Country::class,
            'state' => State::class,
            'city' => City::class,
        ]);
    }

    protected function registerCommands(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([InspectShippingOwnership::class]);
        }
    }

    protected function registerCommandSchedules(): void
    {
        $this->app->booted(function () {
            $schedule = $this->app->make(Schedule::class);
            $schedule->job(new FanOutTenantsJob(ReconcileWholeOrderFulfillment::class))->everyFiveMinutes();
            $schedule->job(new FanOutTenantsJob(QueueShipmentExceptionNotices::class))
                ->name('shipping:queue-exception-notices')->everyFiveMinutes()->withoutOverlapping();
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
