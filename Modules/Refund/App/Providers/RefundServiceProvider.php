<?php

declare(strict_types=1);

namespace Modules\Refund\App\Providers;

use App\Jobs\Tenancy\FanOutTenantsJob;
use Illuminate\Console\Scheduling\Schedule;
use Modules\Refund\App\Contracts\RefundCommissionClawbackReplayInterface;
use Modules\Refund\App\Contracts\RefundCommissionClawbackReplayRepositoryInterface;
use Modules\Refund\App\Contracts\RefundDetailReadInterface;
use Modules\Refund\App\Contracts\RefundDetailRepositoryInterface;
use Modules\Refund\App\Contracts\RefundFundingRepositoryInterface;
use Modules\Refund\App\Contracts\RefundReconciliationRepositoryInterface;
use Modules\Refund\App\Contracts\RefundRepositoryInterface;
use Modules\Refund\App\Contracts\RefundServiceInterface;
use Modules\Refund\App\Contracts\RefundSettlementRepositoryInterface;
use Modules\Refund\App\Contracts\SettledRefundLinesReadInterface;
use Modules\Refund\App\Contracts\SettledRefundLinesRepositoryInterface;
use Modules\Refund\App\Contracts\TestRefundConfirmationReadInterface;
use Modules\Refund\App\Jobs\ReconcileRefundWork;
use Modules\Refund\App\Repositories\RefundCommissionClawbackReplayRepository;
use Modules\Refund\App\Repositories\RefundFundingRepository;
use Modules\Refund\App\Repositories\RefundReconciliationRepository;
use Modules\Refund\App\Repositories\RefundRepository;
use Modules\Refund\App\Repositories\RefundSettlementRepository;
use Modules\Refund\App\Repositories\SettledRefundLinesRepository;
use Modules\Refund\App\Services\RefundCommissionClawbackReplayService;
use Modules\Refund\App\Services\RefundDetailReadService;
use Modules\Refund\App\Services\RefundService;
use Modules\Refund\App\Services\SettledRefundLinesService;
use Modules\Refund\App\Services\TestRefundConfirmationReadService;
use Nwidart\Modules\Support\ModuleServiceProvider;

class RefundServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Refund';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'refund';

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

    public function boot(): void
    {
        parent::boot();
        $this->app->booted(fn () => $this->app->make(Schedule::class)
            ->job(new FanOutTenantsJob(ReconcileRefundWork::class))
            ->name('refund-reconciliation-work')->everyFiveMinutes()->withoutOverlapping(5)->onOneServer());
    }

    protected function registerServices(): void
    {
        $this->app->bind(RefundSettlementRepositoryInterface::class, RefundSettlementRepository::class);
        $this->app->bind(RefundFundingRepositoryInterface::class, RefundFundingRepository::class);
        $this->app->bind(RefundReconciliationRepositoryInterface::class, RefundReconciliationRepository::class);
        $this->app->bind(RefundRepositoryInterface::class, RefundRepository::class);
        $this->app->bind(RefundDetailRepositoryInterface::class, RefundRepositoryInterface::class);
        $this->app->bind(RefundDetailReadInterface::class, RefundDetailReadService::class);
        $this->app->bind(RefundServiceInterface::class, RefundService::class);
        $this->app->bind(SettledRefundLinesRepositoryInterface::class, SettledRefundLinesRepository::class);
        $this->app->bind(SettledRefundLinesReadInterface::class, SettledRefundLinesService::class);
        $this->app->bind(RefundCommissionClawbackReplayRepositoryInterface::class, RefundCommissionClawbackReplayRepository::class);
        $this->app->bind(RefundCommissionClawbackReplayInterface::class, RefundCommissionClawbackReplayService::class);
        $this->app->bind(TestRefundConfirmationReadInterface::class, TestRefundConfirmationReadService::class);
    }

    /**
     * Delegates to the parent for normal module config, then merges
     * refund-owned ACL definitions into the global acl/tenant-acl/vendor-acl
     * keys (admin, tenant, and vendor surfaces respectively).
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
