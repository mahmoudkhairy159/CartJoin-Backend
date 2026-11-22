<?php

declare(strict_types=1);

namespace Modules\MarketplaceOps\App\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\MarketplaceOps\App\Console\ReconcileServiceTargets;
use Modules\MarketplaceOps\App\Contracts\OperationsQueueRepositoryInterface;
use Modules\MarketplaceOps\App\Contracts\OperationsRepositoryInterface;
use Modules\MarketplaceOps\App\Contracts\OperationsServiceInterface;
use Modules\MarketplaceOps\App\Contracts\OrderOperationsCommitmentReadInterface;
use Modules\MarketplaceOps\App\Contracts\OrderOperationsCommitmentRepositoryInterface;
use Modules\MarketplaceOps\App\Contracts\ServiceTargetProjectorInterface;
use Modules\MarketplaceOps\App\Contracts\ServiceTargetRepositoryInterface;
use Modules\MarketplaceOps\App\Listeners\QueueOrderTarget;
use Modules\MarketplaceOps\App\Models\OrderServiceTarget;
use Modules\MarketplaceOps\App\Observers\OrderOperationsCommitmentObserver;
use Modules\MarketplaceOps\App\Repositories\OperationsQueueRepository;
use Modules\MarketplaceOps\App\Repositories\OperationsRepository;
use Modules\MarketplaceOps\App\Repositories\OrderOperationsCommitmentRepository;
use Modules\MarketplaceOps\App\Repositories\ServiceTargetRepository;
use Modules\MarketplaceOps\App\Services\OperationsService;
use Modules\MarketplaceOps\App\Services\OrderOperationsCommitmentService;
use Modules\MarketplaceOps\App\Services\ServiceTargetProjector;
use Modules\MarketplaceOps\App\Services\VendorPublicationRequirements;
use Modules\Order\App\Events\OrderCancelled;
use Modules\Order\App\Events\OrderConfirmed;
use Modules\Order\App\Events\OrderStatusChanged;
use Modules\Product\App\Contracts\VendorOfferVisibilityInterface;
use Modules\Product\App\Contracts\VendorPublicationRequirementsInterface;

final class MarketplaceOpsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(OrderOperationsCommitmentRepositoryInterface::class, OrderOperationsCommitmentRepository::class);
        $this->app->bind(OrderOperationsCommitmentReadInterface::class, OrderOperationsCommitmentService::class);
        $this->app->bind(VendorPublicationRequirementsInterface::class, VendorPublicationRequirements::class);
        $this->app->bind(VendorOfferVisibilityInterface::class, VendorPublicationRequirements::class);
        $this->app->bind(OperationsServiceInterface::class, OperationsService::class);
        $this->app->bind(OperationsRepositoryInterface::class, OperationsRepository::class);
        $this->app->bind(OperationsQueueRepositoryInterface::class, OperationsQueueRepository::class);
        $this->app->bind(ServiceTargetProjectorInterface::class, ServiceTargetProjector::class);
        $this->app->bind(ServiceTargetRepositoryInterface::class, ServiceTargetRepository::class);
        foreach (['acl' => 'acl', 'tenant_acl' => 'tenant-acl', 'vendor_acl' => 'vendor-acl'] as $file => $key) {
            $this->mergeConfigFrom(module_path('MarketplaceOps', 'config/'.$file.'.php'), $key);
        }
    }

    public function boot(): void
    {
        OrderServiceTarget::observe(OrderOperationsCommitmentObserver::class);
        $this->loadMigrationsFrom(module_path('MarketplaceOps', 'Database/migrations'));
        $this->loadTranslationsFrom(module_path('MarketplaceOps', 'lang'), 'marketplaceops');
        foreach (['admin-api', 'tenant-api', 'vendor-api'] as $surface) {
            $this->loadRoutesFrom(module_path('MarketplaceOps', 'routes/'.$surface.'.php'));
        }
        foreach ([OrderConfirmed::class, OrderStatusChanged::class, OrderCancelled::class] as $event) {
            Event::listen($event, [QueueOrderTarget::class, 'handle']);
        }
        $this->commands([ReconcileServiceTargets::class]);
        $this->app->booted(fn () => $this->app->make(Schedule::class)->command('marketplace-operations:reconcile')->hourly()->onOneServer()->withoutOverlapping());
    }
}
