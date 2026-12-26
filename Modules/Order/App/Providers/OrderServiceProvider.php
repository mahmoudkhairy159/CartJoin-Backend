<?php

declare(strict_types=1);

namespace Modules\Order\App\Providers;

use App\Jobs\Tenancy\FanOutTenantsJob;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Order\App\Contracts\AdminOrderDropdownRepositoryInterface;
use Modules\Order\App\Contracts\AdminOrderDropdownServiceInterface;
use Modules\Order\App\Contracts\CartRecoveryPurchaseReadInterface;
use Modules\Order\App\Contracts\CartRecoveryPurchaseRepositoryInterface;
use Modules\Order\App\Contracts\CohortPurchaseIdentityReadInterface;
use Modules\Order\App\Contracts\CohortPurchaseIdentityRepositoryInterface;
use Modules\Order\App\Contracts\CohortPurchasePlacementInterface;
use Modules\Order\App\Contracts\CommissionAdjustmentReferenceReadInterface;
use Modules\Order\App\Contracts\CommissionAdjustmentReferenceRepositoryInterface;
use Modules\Order\App\Contracts\EffectiveShippingAddressInterface;
use Modules\Order\App\Contracts\FulfillmentPublicationInterface;
use Modules\Order\App\Contracts\FulfillmentPublicationRepositoryInterface;
use Modules\Order\App\Contracts\MerchantLifecycleCommerceReadInterface;
use Modules\Order\App\Contracts\MerchantLifecycleCommerceRepositoryInterface;
use Modules\Order\App\Contracts\OrderAddressCorrectionRepositoryInterface;
use Modules\Order\App\Contracts\OrderAddressCorrectionServiceInterface;
use Modules\Order\App\Contracts\OrderExportRepositoryInterface;
use Modules\Order\App\Contracts\OrderExportServiceInterface;
use Modules\Order\App\Contracts\OrderFulfillmentInterface;
use Modules\Order\App\Contracts\OrderFulfillmentRepositoryInterface;
use Modules\Order\App\Contracts\OrderItemRepositoryInterface;
use Modules\Order\App\Contracts\OrderOperationsConfirmationReadInterface;
use Modules\Order\App\Contracts\OrderOperationsPhysicalReceiptReadInterface;
use Modules\Order\App\Contracts\OrderOperationsPlacementInterface;
use Modules\Order\App\Contracts\OrderOperationsReadInterface;
use Modules\Order\App\Contracts\OrderOperationsReadRepositoryInterface;
use Modules\Order\App\Contracts\OrderOperationsReceiptRepositoryInterface;
use Modules\Order\App\Contracts\OrderQuantityReductionRepositoryInterface;
use Modules\Order\App\Contracts\OrderReplacementInterface;
use Modules\Order\App\Contracts\OrderReplacementRepositoryInterface;
use Modules\Order\App\Contracts\OrderRepositoryInterface;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\Contracts\PaidOrderItemBasisInterface;
use Modules\Order\App\Contracts\PaidOrderItemBasisRepositoryInterface;
use Modules\Order\App\Contracts\PhysicalTestProvenanceReadInterface;
use Modules\Order\App\Jobs\PublishPendingFulfillmentReceipts;
use Modules\Order\App\Jobs\RetryOrderSettlements;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Order\App\Models\OrderStatusHistory;
use Modules\Order\App\Observers\CohortItemOwnerObserver;
use Modules\Order\App\Observers\CohortOrderIdentityObserver;
use Modules\Order\App\Observers\OrderOperationsObserver;
use Modules\Order\App\Repositories\AdminOrderDropdownRepository;
use Modules\Order\App\Repositories\CartRecoveryPurchaseRepository;
use Modules\Order\App\Repositories\CohortPurchaseIdentityRepository;
use Modules\Order\App\Repositories\CommissionAdjustmentReferenceRepository;
use Modules\Order\App\Repositories\FulfillmentPublicationRepository;
use Modules\Order\App\Repositories\MerchantLifecycleCommerceRepository;
use Modules\Order\App\Repositories\OrderAddressCorrectionRepository;
use Modules\Order\App\Repositories\OrderExportRepository;
use Modules\Order\App\Repositories\OrderFulfillmentRepository;
use Modules\Order\App\Repositories\OrderItemRepository;
use Modules\Order\App\Repositories\OrderOperationsReadRepository;
use Modules\Order\App\Repositories\OrderOperationsReceiptRepository;
use Modules\Order\App\Repositories\OrderQuantityReductionRepository;
use Modules\Order\App\Repositories\OrderReplacementRepository;
use Modules\Order\App\Repositories\OrderRepository;
use Modules\Order\App\Repositories\PaidOrderItemBasisRepository;
use Modules\Order\App\Services\AdminOrderDropdownService;
use Modules\Order\App\Services\CartRecoveryPurchaseReadService;
use Modules\Order\App\Services\CohortPurchaseIdentityReadService;
use Modules\Order\App\Services\CohortPurchasePlacementService;
use Modules\Order\App\Services\CommissionAdjustmentReferenceReadService;
use Modules\Order\App\Services\FulfillmentPublicationService;
use Modules\Order\App\Services\MerchantLifecycleCommerceReadService;
use Modules\Order\App\Services\OrderAddressCorrectionService;
use Modules\Order\App\Services\OrderExportService;
use Modules\Order\App\Services\OrderFulfillmentService;
use Modules\Order\App\Services\OrderOperationsConfirmationReadService;
use Modules\Order\App\Services\OrderOperationsPhysicalReceiptReadService;
use Modules\Order\App\Services\OrderOperationsPlacementService;
use Modules\Order\App\Services\OrderOperationsProducerContext;
use Modules\Order\App\Services\OrderOperationsReadService;
use Modules\Order\App\Services\OrderReplacementService;
use Modules\Order\App\Services\OrderService;
use Modules\Order\App\Services\PaidOrderItemBasisService;
use Modules\Order\App\Services\PhysicalTestProvenanceReadService;
use Nwidart\Modules\Traits\PathNamespace;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class OrderServiceProvider extends ServiceProvider
{
    use PathNamespace;

    protected string $name = 'Order';

    protected string $nameLower = 'order';

    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    public function boot(): void
    {
        Order::observe(OrderOperationsObserver::class);
        OrderStatusHistory::observe(OrderOperationsObserver::class);
        foreach ([TransactionRolledBack::class, TransactionCommitted::class] as $transactionEvent) {
            Event::listen($transactionEvent,
                fn ($event) => app(OrderOperationsProducerContext::class)->leaveTransaction($event->connection->transactionLevel()));
        }
        Order::observe(CohortOrderIdentityObserver::class);
        OrderItem::observe(CohortItemOwnerObserver::class);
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
        $this->app->bind(\Modules\Order\App\Contracts\OrderAmendmentGuardInterface::class, \Modules\Order\App\Services\OrderAmendmentGuard::class);
        $this->app->bind(\Modules\Order\App\Contracts\OrderQuantityReductionServiceInterface::class, \Modules\Order\App\Services\OrderQuantityReductionService::class);
        $this->app->bind(\Modules\Order\App\Contracts\BuyerOrderChangeRequestRepositoryInterface::class, \Modules\Order\App\Repositories\BuyerOrderChangeRequestRepository::class);
        $this->app->bind(\Modules\Order\App\Contracts\BuyerOrderChangeRequestServiceInterface::class, \Modules\Order\App\Services\BuyerOrderChangeRequestService::class);
        $this->app->bind(OrderExportServiceInterface::class, OrderExportService::class);
        $this->app->bind(MerchantLifecycleCommerceRepositoryInterface::class, MerchantLifecycleCommerceRepository::class);
        $this->app->bind(MerchantLifecycleCommerceReadInterface::class, MerchantLifecycleCommerceReadService::class);
        $this->app->register(EventServiceProvider::class);
        $this->app->register(RouteServiceProvider::class);
        $this->registerServices();
    }

    protected function registerServices(): void
    {
        $this->app->bind(CommissionAdjustmentReferenceReadInterface::class, CommissionAdjustmentReferenceReadService::class);
        $this->app->bind(CommissionAdjustmentReferenceRepositoryInterface::class, CommissionAdjustmentReferenceRepository::class);
        $this->app->bind(OrderOperationsReceiptRepositoryInterface::class, OrderOperationsReceiptRepository::class);
        $this->app->bind(OrderOperationsReadRepositoryInterface::class, OrderOperationsReadRepository::class);
        $this->app->scoped(OrderOperationsProducerContext::class);
        $this->app->bind(OrderOperationsPlacementInterface::class, OrderOperationsPlacementService::class);
        $this->app->bind(OrderOperationsReadInterface::class, OrderOperationsReadService::class);
        $this->app->bind(OrderOperationsPhysicalReceiptReadInterface::class, OrderOperationsPhysicalReceiptReadService::class);
        $this->app->bind(OrderOperationsConfirmationReadInterface::class, OrderOperationsConfirmationReadService::class);
        $this->app->bind(CohortPurchasePlacementInterface::class, CohortPurchasePlacementService::class);
        $this->app->bind(CohortPurchaseIdentityReadInterface::class, CohortPurchaseIdentityReadService::class);
        $this->app->bind(PhysicalTestProvenanceReadInterface::class, PhysicalTestProvenanceReadService::class);
        $this->app->bind(CartRecoveryPurchaseReadInterface::class, CartRecoveryPurchaseReadService::class);
        $this->app->bind(CartRecoveryPurchaseRepositoryInterface::class, CartRecoveryPurchaseRepository::class);
        $this->app->bind(PaidOrderItemBasisInterface::class, PaidOrderItemBasisService::class);
        $this->app->bind(FulfillmentPublicationInterface::class, FulfillmentPublicationService::class);
        $this->app->bind(FulfillmentPublicationRepositoryInterface::class, FulfillmentPublicationRepository::class);
        $this->app->bind(OrderAddressCorrectionRepositoryInterface::class, OrderAddressCorrectionRepository::class);
        $this->app->bind(OrderAddressCorrectionServiceInterface::class, OrderAddressCorrectionService::class);
        $this->app->bind(EffectiveShippingAddressInterface::class, OrderAddressCorrectionService::class);
        $this->app->bind(OrderFulfillmentInterface::class, OrderFulfillmentService::class);
        $this->app->bind(OrderFulfillmentRepositoryInterface::class, OrderFulfillmentRepository::class);
        $this->app->bind(OrderReplacementInterface::class, OrderReplacementService::class);
        $this->app->bind(OrderExportRepositoryInterface::class, OrderExportRepository::class);
        $this->app->bind(OrderQuantityReductionRepositoryInterface::class, OrderQuantityReductionRepository::class);
        $this->app->bind(OrderReplacementRepositoryInterface::class, OrderReplacementRepository::class);
        $this->app->bind(CohortPurchaseIdentityRepositoryInterface::class, CohortPurchaseIdentityRepository::class);
        $this->app->bind(PaidOrderItemBasisRepositoryInterface::class, PaidOrderItemBasisRepository::class);
        $this->app->bind(OrderItemRepositoryInterface::class, OrderItemRepository::class);
        $this->app->bind(OrderRepositoryInterface::class, OrderRepository::class);
        $this->app->bind(OrderServiceInterface::class, OrderService::class);
        $this->app->bind(AdminOrderDropdownRepositoryInterface::class, AdminOrderDropdownRepository::class);
        $this->app->bind(AdminOrderDropdownServiceInterface::class, AdminOrderDropdownService::class);

        // Checkout orchestration no longer lives here. `CheckoutServiceInterface`
        // and the `PaymentInitiatorInterface` port both moved to
        // Modules/Invoice, which now owns the checkout flow end-to-end:
        // checkout's unit of work is the umbrella Invoice, and the orders it
        // creates are that invoice's children. Order keeps only the
        // post-checkout lifecycle (status transitions, notes, fulfilment).
    }

    protected function registerMorphMap(): void
    {
        Relation::morphMap([
            'order' => Order::class,
        ]);
    }

    protected function registerCommands(): void {}

    protected function registerCommandSchedules(): void
    {
        $this->app->booted(function () {
            $this->app->make(Schedule::class)->job(new FanOutTenantsJob(RetryOrderSettlements::class))->everyFiveMinutes();
            $this->app->make(Schedule::class)->job(new FanOutTenantsJob(\Modules\Order\App\Jobs\RefundCancelledOrders::class))->everyFiveMinutes();
            $this->app->make(Schedule::class)->job(new FanOutTenantsJob(\Modules\Order\App\Jobs\ReconcileOrderQuantityReductions::class))->everyFiveMinutes();
            $this->app->make(Schedule::class)->job(new FanOutTenantsJob(PublishPendingFulfillmentReceipts::class))->everyMinute();
            $this->app->make(Schedule::class)->call(fn () => $this->app->make(OrderExportServiceInterface::class)->reconcile())
                ->name('order-exports:reconcile')->everyFiveMinutes()->withoutOverlapping();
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
