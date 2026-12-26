<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Providers;

use App\Jobs\Tenancy\FanOutTenantsJob;
use Illuminate\Console\Scheduling\Schedule;
use Modules\Coupon\App\Contracts\CouponBatchRepositoryInterface;
use Modules\Coupon\App\Contracts\CouponPriceResolverInterface;
use Modules\Coupon\App\Contracts\CouponRedemptionHistoryRepositoryInterface;
use Modules\Coupon\App\Contracts\CouponRedemptionRepositoryInterface;
use Modules\Coupon\App\Contracts\CouponRedemptionServiceInterface;
use Modules\Coupon\App\Contracts\CouponRepositoryInterface;
use Modules\Coupon\App\Contracts\CouponServiceInterface;
use Modules\Coupon\App\Jobs\ReconcileInvoiceCouponRedemptions;
use Modules\Coupon\App\Repositories\CouponBatchRepository;
use Modules\Coupon\App\Repositories\CouponRedemptionRepository;
use Modules\Coupon\App\Repositories\CouponRepository;
use Modules\Coupon\App\Services\CouponPriceResolver;
use Modules\Coupon\App\Services\CouponRedemptionService;
use Modules\Coupon\App\Services\CouponService;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Nwidart\Modules\Support\ModuleServiceProvider;

class CouponServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Coupon';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'coupon';

    /**
     * Provider classes to register.
     *
     * @var string[]
     */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    public function register(): void
    {
        parent::register();

        $this->registerServices();
    }

    protected function configureSchedules(Schedule $schedule): void
    {
        if ($this->app->bound(InvoiceServiceInterface::class)) {
            $schedule->job(new FanOutTenantsJob(ReconcileInvoiceCouponRedemptions::class))->everyFiveMinutes();
        }
    }

    /**
     * Bind service contracts to their concrete implementations.
     *
     * CouponPriceResolverInterface is the single contract price-computing
     * consumers (Modules\Pricing's CouponStage) depend on instead of
     * importing Coupon's Eloquent models — REQ-042-005, mirroring the
     * FlashSale module's FlashSalePriceResolverInterface.
     *
     */
    protected function registerServices(): void
    {
        $this->app->bind(CouponRepositoryInterface::class, CouponRepository::class);
        $this->app->bind(CouponBatchRepositoryInterface::class, CouponBatchRepository::class);
        $this->app->bind(CouponRedemptionRepositoryInterface::class, CouponRedemptionRepository::class);
        $this->app->bind(CouponServiceInterface::class, CouponService::class);
        $this->app->bind(CouponRedemptionHistoryRepositoryInterface::class, CouponRedemptionRepository::class);
        $this->app->bind(CouponRedemptionServiceInterface::class, CouponRedemptionService::class);
        $this->app->bind(CouponPriceResolverInterface::class, CouponPriceResolver::class);
    }

    /**
     * Register config. Delegates to the parent for normal module config,
     * then merges the ACL definitions into the global acl/tenant-acl keys
     * so the permission:/tenantPermission: middleware can resolve this
     * module's keys (REQ-042-007).
     */
    protected function registerConfig(): void
    {
        parent::registerConfig();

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
