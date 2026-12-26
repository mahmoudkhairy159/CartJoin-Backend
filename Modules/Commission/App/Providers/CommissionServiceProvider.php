<?php

declare(strict_types=1);

namespace Modules\Commission\App\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Modules\Commission\App\Actions\CreateCommissionAdjustmentAction;
use Modules\Commission\App\Actions\CreateOrderItemCommissionAction;
use Modules\Commission\App\Actions\ReverseCommissionAction;
use Modules\Commission\App\Builders\CommissionBaseBuilder;
use Modules\Commission\App\Calculators\CommissionCalculator;
use Modules\Commission\App\Contracts\CommissionAdjustmentRepositoryInterface;
use Modules\Commission\App\Contracts\CommissionAvailabilityInterface;
use Modules\Commission\App\Contracts\CommissionAvailabilityRepositoryInterface;
use Modules\Commission\App\Contracts\CommissionClawbackPortInterface;
use Modules\Commission\App\Contracts\CommissionFinanceReportInterface;
use Modules\Commission\App\Contracts\CommissionFinanceReportRepositoryInterface;
use Modules\Commission\App\Contracts\CommissionLedgerRepositoryInterface;
use Modules\Commission\App\Contracts\CommissionLedgerServiceInterface;
use Modules\Commission\App\Contracts\CommissionPreviewServiceInterface;
use Modules\Commission\App\Contracts\CommissionRuleRepositoryInterface;
use Modules\Commission\App\Contracts\CommissionRuleServiceInterface;
use Modules\Commission\App\Contracts\CommissionServiceInterface;
use Modules\Commission\App\Contracts\CommissionSettlementReviewReadInterface;
use Modules\Commission\App\Contracts\OrderItemCommissionRepositoryInterface;
use Modules\Commission\App\Jobs\RepairCommissionAvailability;
use Modules\Commission\App\Ports\RefundClawbackHandler;
use Modules\Commission\App\Queries\CommissionSettlementQuery;
use Modules\Commission\App\Repositories\CommissionAdjustmentRepository;
use Modules\Commission\App\Repositories\CommissionAvailabilityRepository;
use Modules\Commission\App\Repositories\CommissionFinanceReportRepository;
use Modules\Commission\App\Repositories\CommissionLedgerRepository;
use Modules\Commission\App\Repositories\CommissionRuleRepository;
use Modules\Commission\App\Repositories\OrderItemCommissionRepository;
use Modules\Commission\App\Resolvers\CommissionRuleResolver;
use Modules\Commission\App\Services\CommissionAvailabilityService;
use Modules\Commission\App\Services\CommissionFinanceReportService;
use Modules\Commission\App\Services\CommissionLedgerService;
use Modules\Commission\App\Services\CommissionPreviewService;
use Modules\Commission\App\Services\CommissionRuleService;
use Modules\Commission\App\Services\CommissionService;
use Modules\Commission\App\Support\CommissionPolicy;
use Nwidart\Modules\Support\ModuleServiceProvider;

class CommissionServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Commission';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'commission';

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
     * Bind the service interface, the domain components (so they can be
     * swapped or decorated), and — critically — the 'commission.refund-clawback'
     * container key that RefundService::attemptCommissionClawback() resolves.
     */
    protected function registerServices(): void
    {
        $this->app->bind(CommissionPolicy::class);
        $this->app->bind(CommissionFinanceReportRepositoryInterface::class, CommissionFinanceReportRepository::class);
        $this->app->bind(CommissionRuleRepositoryInterface::class, CommissionRuleRepository::class);
        $this->app->bind(OrderItemCommissionRepositoryInterface::class, OrderItemCommissionRepository::class);
        $this->app->bind(CommissionAdjustmentRepositoryInterface::class, CommissionAdjustmentRepository::class);
        $this->app->bind(CommissionRuleResolver::class);
        $this->app->bind(CommissionBaseBuilder::class);
        $this->app->bind(CommissionCalculator::class);
        $this->app->bind(CommissionSettlementQuery::class);

        $this->app->bind(CreateOrderItemCommissionAction::class);
        $this->app->bind(ReverseCommissionAction::class);
        $this->app->bind(CreateCommissionAdjustmentAction::class);

        $this->app->bind(CommissionLedgerRepositoryInterface::class, CommissionLedgerRepository::class);
        $this->app->bind(CommissionLedgerServiceInterface::class, CommissionLedgerService::class);
        $this->app->bind(CommissionRuleServiceInterface::class, CommissionRuleService::class);
        $this->app->bind(CommissionPreviewServiceInterface::class, CommissionPreviewService::class);

        // Façade — the contract other modules bind against.
        $this->app->bind(CommissionServiceInterface::class, CommissionService::class);
        $this->app->bind(CommissionSettlementReviewReadInterface::class, CommissionSettlementQuery::class);
        $this->app->bind(CommissionFinanceReportInterface::class, CommissionFinanceReportService::class);
        $this->app->bind(CommissionAvailabilityRepositoryInterface::class, CommissionAvailabilityRepository::class);
        $this->app->bind(CommissionAvailabilityInterface::class, CommissionAvailabilityService::class);

        // The clawback port. Bound to the exact container key Refund's
        // shipped code already resolves; before this bind, Refund silently
        // no-ops clawback on a BindingResolutionException.
        $this->app->bind('commission.refund-clawback', RefundClawbackHandler::class);
        $this->app->bind(CommissionClawbackPortInterface::class, RefundClawbackHandler::class);
    }

    /**
     * Delegates to the parent for normal module config, then merges
     * commission-owned ACL definitions into the global acl/tenant-acl/vendor-acl
     * keys (admin, tenant, and vendor surfaces respectively).
     */
    protected function configureSchedules(Schedule $schedule): void
    {
        $schedule->job(new RepairCommissionAvailability)->everyFiveMinutes();
    }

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
