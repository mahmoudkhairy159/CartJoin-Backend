<?php

declare(strict_types=1);

namespace Modules\Reports\App\Providers;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Jobs\Tenancy\FanOutTenantsJob;
use Illuminate\Console\Scheduling\Schedule;
use Modules\Reports\App\Console\RefreshLegacyProfitSnapshots;
use Modules\Reports\App\Contracts\BranchOperationsInterface;
use Modules\Reports\App\Contracts\BranchOperationsRepositoryInterface;
use Modules\Reports\App\Contracts\CohortReportRepositoryInterface;
use Modules\Reports\App\Contracts\CohortReportServiceInterface;
use Modules\Reports\App\Contracts\CommerceReportReadRepositoryInterface;
use Modules\Reports\App\Contracts\CommerceReportSnapshotRepositoryInterface;
use Modules\Reports\App\Contracts\CouponCampaignReportRepositoryInterface;
use Modules\Reports\App\Contracts\MerchantLifecycleAggregateInterface;
use Modules\Reports\App\Contracts\MerchantLifecycleReportRepositoryInterface;
use Modules\Reports\App\Contracts\MerchantLifecycleReportServiceInterface;
use Modules\Reports\App\Contracts\OrderOperationsAggregateInterface;
use Modules\Reports\App\Contracts\OrderOperationsReportRepositoryInterface;
use Modules\Reports\App\Contracts\OrderOperationsReportServiceInterface;
use Modules\Reports\App\Contracts\ProfitReportRepositoryInterface;
use Modules\Reports\App\Contracts\ProfitSnapshotRefreshInterface;
use Modules\Reports\App\Contracts\ProfitSnapshotRefreshRepositoryInterface;
use Modules\Reports\App\Contracts\ReportExportFileRepositoryInterface;
use Modules\Reports\App\Contracts\ReportServiceInterface;
use Modules\Reports\App\Contracts\ShoppingFunnelAggregateInterface;
use Modules\Reports\App\Contracts\ShoppingFunnelReportRepositoryInterface;
use Modules\Reports\App\Contracts\ShoppingFunnelReportServiceInterface;
use Modules\Reports\App\Jobs\CleanOldReportSnapshotsJob;
use Modules\Reports\App\Jobs\GenerateReportsSnapshotsJob;
use Modules\Reports\App\Jobs\ReconcileCustomerCohortGenerations;
use Modules\Reports\App\Jobs\ReconcileMerchantLifecycleWork;
use Modules\Reports\App\Jobs\ReconcileOrderOperationsWork;
use Modules\Reports\App\Jobs\ReconcileReportExports;
use Modules\Reports\App\Jobs\ReconcileShoppingFunnelWork;
use Modules\Reports\App\Repositories\BranchOperationsRepository;
use Modules\Reports\App\Repositories\CohortReportRepository;
use Modules\Reports\App\Repositories\CommerceReportReadRepository;
use Modules\Reports\App\Repositories\CommerceReportSnapshotRepository;
use Modules\Reports\App\Repositories\CouponCampaignReportRepository;
use Modules\Reports\App\Repositories\MerchantLifecycleReportRepository;
use Modules\Reports\App\Repositories\OrderOperationsReportRepository;
use Modules\Reports\App\Repositories\ProfitReportRepository;
use Modules\Reports\App\Repositories\ProfitSnapshotRefreshRepository;
use Modules\Reports\App\Repositories\ReportExportFileRepository;
use Modules\Reports\App\Repositories\ShoppingFunnelReportRepository;
use Modules\Reports\App\Services\BranchOperationsService;
use Modules\Reports\App\Services\CohortReportService;
use Modules\Reports\App\Services\Generators\CouponCampaignReport;
use Modules\Reports\App\Services\Generators\CustomerCohortGenerator;
use Modules\Reports\App\Services\Generators\DatabaseReportGenerator;
use Modules\Reports\App\Services\Generators\MerchantLifecycleGenerator;
use Modules\Reports\App\Services\Generators\OrderOperationsGenerator;
use Modules\Reports\App\Services\Generators\ProfitReport;
use Modules\Reports\App\Services\Generators\ShoppingFunnelGenerator;
use Modules\Reports\App\Services\MerchantLifecycleReportService;
use Modules\Reports\App\Services\OrderOperationsReportService;
use Modules\Reports\App\Services\ProfitSnapshotRefreshService;
use Modules\Reports\App\Services\ReportService;
use Modules\Reports\App\Services\ShoppingFunnelReportService;
use Modules\Tenant\App\Contracts\TenantExistenceReadInterface;
use Modules\Vendor\App\Contracts\VendorWorkspaceReadInterface;
use Nwidart\Modules\Support\ModuleServiceProvider;

class ReportsServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Reports';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'reports';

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

    public function register(): void
    {
        $this->app->bind(BranchOperationsRepositoryInterface::class, BranchOperationsRepository::class);
        $this->app->bind(CohortReportRepositoryInterface::class, CohortReportRepository::class);
        $this->app->bind(CommerceReportReadRepositoryInterface::class, CommerceReportReadRepository::class);
        $this->app->bind(ProfitReportRepositoryInterface::class, ProfitReportRepository::class);
        $this->app->bind(CouponCampaignReportRepositoryInterface::class, CouponCampaignReportRepository::class);
        $this->app->bind(CommerceReportSnapshotRepositoryInterface::class, CommerceReportSnapshotRepository::class);
        $this->app->bind(BranchOperationsInterface::class, BranchOperationsService::class);
        parent::register();
        $this->app->bind(ProfitSnapshotRefreshRepositoryInterface::class, ProfitSnapshotRefreshRepository::class);
        $this->app->bind(ProfitSnapshotRefreshInterface::class, ProfitSnapshotRefreshService::class);
        $this->app->bind(ReportExportFileRepositoryInterface::class, ReportExportFileRepository::class);
        $this->commands([RefreshLegacyProfitSnapshots::class]);
        $this->app->singleton(CommerceReportSnapshotRepository::class);
        $this->app->bind(CohortReportServiceInterface::class, CohortReportService::class);
        $this->app->bind(ShoppingFunnelAggregateInterface::class, ShoppingFunnelGenerator::class);
        $this->app->bind(ShoppingFunnelReportRepositoryInterface::class, ShoppingFunnelReportRepository::class);
        $this->app->bind(ShoppingFunnelReportServiceInterface::class, ShoppingFunnelReportService::class);
        $this->app->bind(OrderOperationsReportRepositoryInterface::class, OrderOperationsReportRepository::class);
        $this->app->bind(OrderOperationsReportServiceInterface::class, OrderOperationsReportService::class);
        $this->app->bind(OrderOperationsAggregateInterface::class, OrderOperationsGenerator::class);
        $this->app->bind(MerchantLifecycleReportRepositoryInterface::class, MerchantLifecycleReportRepository::class);
        $this->app->bind(MerchantLifecycleReportServiceInterface::class, MerchantLifecycleReportService::class);
        $this->app->bind(MerchantLifecycleAggregateInterface::class, MerchantLifecycleGenerator::class);
        $this->app->bind(ReportServiceInterface::class, function ($app): ReportServiceInterface {
            $records = $app->make(CommerceReportReadRepositoryInterface::class);
            $campaigns = $app->make(CouponCampaignReport::class);
            $profit = $app->make(ProfitReport::class);
            $generators = [];
            foreach (['revenue', 'orders', 'inventory', 'coupons', 'payments', 'shipping', 'products', 'users', 'refunds', 'profit'] as $key) {
                $generators[$key] = new DatabaseReportGenerator($key, $records, $campaigns, $profit);
            }

            $generators['customer-cohorts'] = $app->make(CustomerCohortGenerator::class);

            return new ReportService($app->make(CommerceReportSnapshotRepositoryInterface::class), $app->make(ReportExportFileRepositoryInterface::class), $app->make(TenantExistenceReadInterface::class), $app->make(VendorWorkspaceReadInterface::class), $app->make(TenantContextInterface::class), $generators);
        });
    }

    protected function registerConfig(): void
    {
        parent::registerConfig();
        $this->mergeConfigFrom(module_path($this->name, 'config/acl.php'), 'acl');
        $this->mergeConfigFrom(module_path($this->name, 'config/tenant_acl.php'), 'tenant-acl');
        $this->mergeConfigFrom(module_path($this->name, 'config/vendor_acl.php'), 'vendor-acl');
    }

    /**
     * Define module schedules.
     */
    protected function configureSchedules(Schedule $schedule): void
    {
        $schedule->job(new FanOutTenantsJob(GenerateReportsSnapshotsJob::class))->dailyAt('01:00');
        $schedule->job(new FanOutTenantsJob(CleanOldReportSnapshotsJob::class))->weekly();
        $schedule->job(new ReconcileCustomerCohortGenerations)->everyFiveMinutes();
        $schedule->job(new ReconcileShoppingFunnelWork)->everyFiveMinutes();
        $schedule->job(new ReconcileOrderOperationsWork)->everyFiveMinutes();
        $schedule->job(new ReconcileMerchantLifecycleWork)->everyFiveMinutes();
        $schedule->job(new ReconcileReportExports)->everyFiveMinutes();
    }
}
