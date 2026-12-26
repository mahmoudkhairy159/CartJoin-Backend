<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Providers;

use App\Jobs\Tenancy\FanOutTenantsJob;
use Illuminate\Console\Scheduling\Schedule;
use Modules\SettlementPayout\App\Console\Commands\AdyenSandboxPayout;
use Modules\SettlementPayout\App\Console\ReconcileMerchantStatements;
use Modules\SettlementPayout\App\Contracts\AdyenPayoutSandboxServiceInterface;
use Modules\SettlementPayout\App\Contracts\MerchantLifecycleStatementReadInterface;
use Modules\SettlementPayout\App\Contracts\MerchantStatementEvidenceRepositoryInterface;
use Modules\SettlementPayout\App\Contracts\MerchantStatementReconciliationInterface;
use Modules\SettlementPayout\App\Contracts\PayoutEventRepositoryInterface;
use Modules\SettlementPayout\App\Contracts\PayoutHoldPolicyInterface;
use Modules\SettlementPayout\App\Contracts\PayoutReconciliationRepositoryInterface;
use Modules\SettlementPayout\App\Contracts\PayoutReconciliationServiceInterface;
use Modules\SettlementPayout\App\Contracts\PayoutRepositoryInterface;
use Modules\SettlementPayout\App\Contracts\PayoutSandboxRepositoryInterface;
use Modules\SettlementPayout\App\Contracts\SellerBalanceRepositoryInterface;
use Modules\SettlementPayout\App\Contracts\SellerBalanceServiceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementCurrencyRepositoryInterface;
use Modules\SettlementPayout\App\Contracts\SettlementFinanceExceptionRepositoryInterface;
use Modules\SettlementPayout\App\Contracts\SettlementFinanceExceptionServiceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementGenerationRunRepositoryInterface;
use Modules\SettlementPayout\App\Contracts\SettlementGenerationRunServiceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementGenerationServiceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementLineRepositoryInterface;
use Modules\SettlementPayout\App\Contracts\SettlementPaymentEvidenceRepositoryInterface;
use Modules\SettlementPayout\App\Contracts\SettlementPaymentEvidenceServiceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementPayoutServiceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementPostingEvidenceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementRepositoryInterface;
use Modules\SettlementPayout\App\Contracts\SettlementSettingServiceInterface;
use Modules\SettlementPayout\App\Contracts\StatementExportRepositoryInterface;
use Modules\SettlementPayout\App\Contracts\StatementExportServiceInterface;
use Modules\SettlementPayout\App\Contracts\StatementLedgerRepositoryInterface;
use Modules\SettlementPayout\App\Contracts\TenantVendorSettlementSettingRepositoryInterface;
use Modules\SettlementPayout\App\Jobs\DiscoverDueSettlementPeriodsJob;
use Modules\SettlementPayout\App\Jobs\DiscoverSubsidyFinanceExceptionsJob;
use Modules\SettlementPayout\App\Jobs\RepairFinanceStatementExports;
use Modules\SettlementPayout\App\Repositories\MerchantStatementEvidenceRepository;
use Modules\SettlementPayout\App\Repositories\PayoutEventRepository;
use Modules\SettlementPayout\App\Repositories\PayoutReconciliationRepository;
use Modules\SettlementPayout\App\Repositories\PayoutRepository;
use Modules\SettlementPayout\App\Repositories\PayoutSandboxRepository;
use Modules\SettlementPayout\App\Repositories\SellerBalanceRepository;
use Modules\SettlementPayout\App\Repositories\SettlementCurrencyRepository;
use Modules\SettlementPayout\App\Repositories\SettlementFinanceExceptionRepository;
use Modules\SettlementPayout\App\Repositories\SettlementGenerationRunRepository;
use Modules\SettlementPayout\App\Repositories\SettlementLineRepository;
use Modules\SettlementPayout\App\Repositories\SettlementPaymentEvidenceRepository;
use Modules\SettlementPayout\App\Repositories\SettlementRepository;
use Modules\SettlementPayout\App\Repositories\StatementExportRepository;
use Modules\SettlementPayout\App\Repositories\StatementLedgerRepository;
use Modules\SettlementPayout\App\Repositories\TenantVendorSettlementSettingRepository;
use Modules\SettlementPayout\App\Services\AdyenPayoutSandboxService;
use Modules\SettlementPayout\App\Services\MerchantStatementReconciliationService;
use Modules\SettlementPayout\App\Services\PayoutReconciliationService;
use Modules\SettlementPayout\App\Services\SellerBalanceService;
use Modules\SettlementPayout\App\Services\SettlementFinanceExceptionService;
use Modules\SettlementPayout\App\Services\SettlementGenerationRunService;
use Modules\SettlementPayout\App\Services\SettlementGenerationService;
use Modules\SettlementPayout\App\Services\SettlementPaymentEvidenceService;
use Modules\SettlementPayout\App\Services\SettlementPayoutService;
use Modules\SettlementPayout\App\Services\SettlementPeriodResolver;
use Modules\SettlementPayout\App\Services\SettlementSettingService;
use Modules\SettlementPayout\App\Services\StatementExportService;
use Modules\SettlementPayout\App\Services\TenantPayoutHoldPolicy;
use Modules\Tenant\App\Exceptions\TenantFinanceHistoryRetained;
use Modules\Tenant\App\Models\Tenant;
use Nwidart\Modules\Support\ModuleServiceProvider;

class SettlementPayoutServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'SettlementPayout';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'settlementpayout';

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
        Tenant::deleting(static function (Tenant $tenant): void {
            if (app(SettlementRepositoryInterface::class)->hasTenantFinancialHistory((int) $tenant->id)) {
                throw new TenantFinanceHistoryRetained;
            }
        });
        $this->commands([ReconcileMerchantStatements::class, AdyenSandboxPayout::class]);
        $this->app->afterResolving(Schedule::class, static function ($schedule): void {
            $schedule->command('settlements:reconcile-merchant-statements')->hourly()->withoutOverlapping();
            $schedule->job(new RepairFinanceStatementExports, 'maintenance')
                ->everyFiveMinutes()->name('settlements:repair-finance-statement-exports')->withoutOverlapping();
            $schedule->job(new DiscoverSubsidyFinanceExceptionsJob, 'maintenance')
                ->everyFiveMinutes()->name('settlements:discover-subsidy-finance-exceptions')->withoutOverlapping();
            $schedule->job(new FanOutTenantsJob(DiscoverDueSettlementPeriodsJob::class), 'maintenance')
                ->everyFifteenMinutes()->name('settlements:discover-due-periods')->withoutOverlapping();
        });
    }

    /**
     * Bind repository implementations and the public
     * service contracts that sibling/admin/tenant/vendor surfaces consume.
     */
    protected function registerServices(): void
    {
        $this->app->bind(PayoutSandboxRepositoryInterface::class, PayoutSandboxRepository::class);
        $this->app->bind(SellerBalanceRepositoryInterface::class, SellerBalanceRepository::class);
        $this->app->bind(SettlementCurrencyRepositoryInterface::class, SettlementCurrencyRepository::class);
        $this->app->bind(SettlementPaymentEvidenceRepositoryInterface::class, SettlementPaymentEvidenceRepository::class);
        $this->app->bind(TenantVendorSettlementSettingRepositoryInterface::class, TenantVendorSettlementSettingRepository::class);
        $this->app->bind(SettlementFinanceExceptionRepositoryInterface::class, SettlementFinanceExceptionRepository::class);
        $this->app->bind(PayoutEventRepositoryInterface::class, PayoutEventRepository::class);
        $this->app->bind(SettlementPostingEvidenceInterface::class, SettlementPaymentEvidenceService::class);
        $this->app->bind(StatementExportRepositoryInterface::class, StatementExportRepository::class);
        $this->app->bind(StatementLedgerRepositoryInterface::class, StatementLedgerRepository::class);
        $this->app->bind(StatementExportServiceInterface::class, StatementExportService::class);
        $this->app->bind(MerchantStatementEvidenceRepositoryInterface::class,
            MerchantStatementEvidenceRepository::class);
        $this->app->bind(MerchantStatementReconciliationInterface::class,
            MerchantStatementReconciliationService::class);
        $this->app->bind(MerchantLifecycleStatementReadInterface::class,
            MerchantStatementReconciliationService::class);
        $this->app->bind(SettlementRepositoryInterface::class, SettlementRepository::class);
        $this->app->bind(SettlementLineRepositoryInterface::class, SettlementLineRepository::class);

        $this->app->bind(PayoutRepositoryInterface::class, PayoutRepository::class);
        $this->app->bind(AdyenPayoutSandboxServiceInterface::class, AdyenPayoutSandboxService::class);

        // Internal support.
        $this->app->bind(SettlementPeriodResolver::class);

        // Façades — the contracts other modules and surfaces bind against.
        $this->app->bind(SettlementSettingServiceInterface::class, SettlementSettingService::class);
        $this->app->bind(SettlementGenerationServiceInterface::class, SettlementGenerationService::class);
        $this->app->bind(SettlementFinanceExceptionServiceInterface::class, SettlementFinanceExceptionService::class);
        $this->app->bind(SettlementPayoutServiceInterface::class, SettlementPayoutService::class);
        $this->app->bind(SellerBalanceServiceInterface::class, SellerBalanceService::class);
        $this->app->bind(PayoutReconciliationRepositoryInterface::class, PayoutReconciliationRepository::class);
        $this->app->bind(PayoutReconciliationServiceInterface::class, PayoutReconciliationService::class);
        $this->app->bind(SettlementPaymentEvidenceServiceInterface::class, SettlementPaymentEvidenceService::class);
        $this->app->bind(SettlementGenerationRunRepositoryInterface::class, SettlementGenerationRunRepository::class);
        $this->app->bind(SettlementGenerationRunServiceInterface::class, SettlementGenerationRunService::class);

        // BE-4: tenant payout hold window (setting → return window → 14).
        $this->app->bind(PayoutHoldPolicyInterface::class, TenantPayoutHoldPolicy::class);
    }

    /**
     * Delegates to the parent for normal module config, then merges
     * SettlementPayout-owned ACL definitions into the global acl/tenant-acl/
     * vendor-acl keys (admin, tenant, vendor surfaces respectively).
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
