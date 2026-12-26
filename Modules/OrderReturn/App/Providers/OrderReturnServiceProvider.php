<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Providers;

use App\Jobs\Tenancy\FanOutTenantsJob;
use Illuminate\Console\Scheduling\Schedule;
use Modules\OrderReturn\App\Contracts\ReturnDetailReadInterface;
use Modules\OrderReturn\App\Contracts\ReturnDetailRepositoryInterface;
use Modules\OrderReturn\App\Contracts\ReturnIntakeRepositoryInterface;
use Modules\OrderReturn\App\Contracts\ReturnItemRepositoryInterface;
use Modules\OrderReturn\App\Contracts\ReturnPolicyServiceInterface;
use Modules\OrderReturn\App\Contracts\ReturnRequestRepositoryInterface;
use Modules\OrderReturn\App\Contracts\ReturnServiceInterface;
use Modules\OrderReturn\App\Jobs\ExpireIdleReturns;
use Modules\OrderReturn\App\Jobs\ReconcileReturnRefunds;
use Modules\OrderReturn\App\Repositories\ReturnIntakeRepository;
use Modules\OrderReturn\App\Repositories\ReturnItemRepository;
use Modules\OrderReturn\App\Repositories\ReturnRequestRepository;
use Modules\OrderReturn\App\Services\ReturnDetailReadService;
use Modules\OrderReturn\App\Services\ReturnPolicyService;
use Modules\OrderReturn\App\Services\ReturnService;
use Nwidart\Modules\Support\ModuleServiceProvider;

class OrderReturnServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'OrderReturn';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'orderreturn';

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
     * Register module services.
     */
    public function register(): void
    {
        parent::register();
        $this->registerServices();
    }

    protected function registerServices(): void
    {
        $this->app->bind(ReturnItemRepositoryInterface::class, ReturnItemRepository::class);
        $this->app->bind(ReturnDetailRepositoryInterface::class, ReturnRequestRepository::class);
        $this->app->bind(ReturnIntakeRepositoryInterface::class, ReturnIntakeRepository::class);
        $this->app->bind(ReturnRequestRepositoryInterface::class, ReturnRequestRepository::class);
        $this->app->bind(ReturnDetailReadInterface::class, ReturnDetailReadService::class);
        $this->app->bind(ReturnPolicyServiceInterface::class, ReturnPolicyService::class);
        $this->app->bind(ReturnServiceInterface::class, ReturnService::class);
    }

    public function boot(): void
    {
        parent::boot();

        $this->app->booted(fn () => $this->app->make(Schedule::class)
            ->job(new FanOutTenantsJob(ReconcileReturnRefunds::class))->everyFiveMinutes());
        $this->app->booted(fn () => $this->app->make(Schedule::class)
            ->job(new FanOutTenantsJob(ExpireIdleReturns::class))->hourly());
    }

    /**
     * Normal module config, plus this module's ACL definitions merged into
     * the global admin/tenant/vendor permission trees.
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

        $this->mergeConfigFrom(
            module_path($this->name, 'config/vendor_acl.php'),
            'vendor-acl'
        );
    }
}
