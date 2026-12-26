<?php

declare(strict_types=1);

namespace Modules\Cart\App\Providers;

use App\Jobs\Tenancy\FanOutTenantsJob;
use Illuminate\Console\Scheduling\Schedule;
use Modules\Cart\App\Contracts\CartContextInterface;
use Modules\Cart\App\Contracts\CartItemRepositoryInterface;
use Modules\Cart\App\Contracts\CartMeasurementReadInterface;
use Modules\Cart\App\Contracts\CartQuoteInterface;
use Modules\Cart\App\Contracts\CartRecoveryInterface;
use Modules\Cart\App\Contracts\CartRecoveryRepositoryInterface;
use Modules\Cart\App\Contracts\CartRepositoryInterface;
use Modules\Cart\App\Contracts\CartServiceInterface;
use Modules\Cart\App\Contracts\CohortClaimFactsReadInterface;
use Modules\Cart\App\Contracts\CohortClaimFactsRepositoryInterface;
use Modules\Cart\App\Contracts\GuestShoppingIdentityReadInterface;
use Modules\Cart\App\Contracts\GuestShoppingRepositoryInterface;
use Modules\Cart\App\Contracts\GuestShoppingServiceInterface;
use Modules\Cart\App\Jobs\ExpireCartsJob;
use Modules\Cart\App\Jobs\ScanCartRecovery;
use Modules\Cart\App\Repositories\CartItemRepository;
use Modules\Cart\App\Repositories\CartRecoveryRepository;
use Modules\Cart\App\Repositories\CartRepository;
use Modules\Cart\App\Repositories\CohortClaimFactsRepository;
use Modules\Cart\App\Repositories\GuestShoppingRepository;
use Modules\Cart\App\Services\BuyerPayableCurrencyReadService;
use Modules\Cart\App\Services\CartMeasurementReadService;
use Modules\Cart\App\Services\CartQuoteService;
use Modules\Cart\App\Services\CartRecoveryService;
use Modules\Cart\App\Services\CartService;
use Modules\Cart\App\Services\CohortClaimFactsReadService;
use Modules\Cart\App\Services\GuestShoppingIdentityReadService;
use Modules\Cart\App\Services\GuestShoppingService;
use Modules\Pricing\App\Contracts\BuyerPayableCurrencyInterface;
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
        $this->mergeConfigFrom(module_path($this->name, 'config/tenant_acl.php'), 'tenant-acl');
    }

    protected function registerServices(): void
    {
        $this->app->bind(BuyerPayableCurrencyInterface::class, BuyerPayableCurrencyReadService::class);
        $this->app->bind(CartMeasurementReadInterface::class, CartMeasurementReadService::class);
        $this->app->bind(CartQuoteInterface::class, CartQuoteService::class);
        $this->app->bind(GuestShoppingIdentityReadInterface::class, GuestShoppingIdentityReadService::class);
        $this->app->bind(CohortClaimFactsReadInterface::class, CohortClaimFactsReadService::class);
        $this->app->bind(CartRecoveryInterface::class, CartRecoveryService::class);
        $this->app->bind(GuestShoppingServiceInterface::class, GuestShoppingService::class);
        $this->app->bind(CartItemRepositoryInterface::class, CartItemRepository::class);
        $this->app->bind(CartRepositoryInterface::class, CartRepository::class);
        $this->app->bind(CartRecoveryRepositoryInterface::class, CartRecoveryRepository::class);
        $this->app->bind(GuestShoppingRepositoryInterface::class, GuestShoppingRepository::class);
        $this->app->bind(CohortClaimFactsRepositoryInterface::class, CohortClaimFactsRepository::class);
        $this->app->bind(CartServiceInterface::class, CartService::class);
        $this->app->bind(CartContextInterface::class, CartService::class);
    }

    /**
     * Register the scheduled ExpireCartsJob — runs every 15 minutes.
     * Constitution Principle VII (scheduled jobs registered + documented).
     */
    protected function configureSchedules(Schedule $schedule): void
    {
        $schedule->job(new FanOutTenantsJob(ScanCartRecovery::class))->everyFiveMinutes()
            ->when(fn () => (bool) config('cart.recovery_enabled', false));
        $schedule->job(new FanOutTenantsJob(ExpireCartsJob::class))->everyFifteenMinutes();
    }
}
