<?php

declare(strict_types=1);

namespace Modules\Coupon\App\Providers;

use Modules\Cart\App\Contracts\CouponEligibilityInterface;
use Modules\Coupon\App\Contracts\CouponPriceResolverInterface;
use Modules\Coupon\App\Contracts\CouponRedemptionServiceInterface;
use Modules\Coupon\App\Contracts\CouponServiceInterface;
use Modules\Coupon\App\Services\CartCouponEligibilityService;
use Modules\Coupon\App\Services\CouponPriceResolver;
use Modules\Coupon\App\Services\CouponRedemptionService;
use Modules\Coupon\App\Services\CouponService;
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

    /**
     * Bind service contracts to their concrete implementations.
     *
     * CouponPriceResolverInterface is the single contract price-computing
     * consumers (Modules\Pricing's CouponStage) depend on instead of
     * importing Coupon's Eloquent models — REQ-042-005, mirroring the
     * FlashSale module's FlashSalePriceResolverInterface.
     *
     * CouponEligibilityInterface is Cart's port. Cart declares it but
     * deliberately does not bind it, expecting the Coupon module to supply
     * the implementation; without this binding every Cart applyCoupon() call
     * fails with a 422 "coupon-unavailable".
     */
    protected function registerServices(): void
    {
        $this->app->bind(CouponServiceInterface::class, CouponService::class);
        $this->app->bind(CouponRedemptionServiceInterface::class, CouponRedemptionService::class);
        $this->app->bind(CouponPriceResolverInterface::class, CouponPriceResolver::class);
        $this->app->bind(CouponEligibilityInterface::class, CartCouponEligibilityService::class);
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
