<?php

declare(strict_types=1);

namespace Modules\Cart\App\Providers;

use App\Jobs\Tenancy\FanOutTenantsJob;
use Illuminate\Console\Scheduling\Schedule;
use Modules\Cart\App\Contracts\CartContextInterface;
use Modules\Cart\App\Contracts\CartServiceInterface;
use Modules\Cart\App\Contracts\GuestShoppingServiceInterface;
use Modules\Cart\App\Jobs\ExpireCartsJob;
use Modules\Cart\App\Services\CartService;
use Modules\Cart\App\Services\GuestShoppingService;
use Nwidart\Modules\Support\ModuleServiceProvider;

class CartServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Cart';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'cart';

    /**
     * Command classes to register.
     *
     * @var string[]
     */
    // protected array $commands = [];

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
     * Register the service provider.
     */
    public function register(): void
    {
        parent::register();

        $this->registerServices();
    }

    /**
     * Bind the Cart service contract to its concrete implementation.
     *
     * NOTE: CouponEligibilityInterface and ShippingEstimatorInterface are
     * intentionally NOT bound here — their owning modules (Coupon, Shipping)
     * register the bindings when implemented. Cart resolves them lazily out
     * of the container and degrades to a 422 "feature-unavailable" until then.
     */
    protected function registerServices(): void
    {
        $this->app->bind(GuestShoppingServiceInterface::class, GuestShoppingService::class);
        $this->app->bind(CartServiceInterface::class, CartService::class);
        $this->app->bind(CartContextInterface::class, CartService::class);
    }

    /**
     * Register the scheduled ExpireCartsJob — runs every 15 minutes.
     * Constitution Principle VII (scheduled jobs registered + documented).
     */
    protected function configureSchedules(Schedule $schedule): void
    {
        $schedule->job(new FanOutTenantsJob(ExpireCartsJob::class))->everyFifteenMinutes();
    }
}
