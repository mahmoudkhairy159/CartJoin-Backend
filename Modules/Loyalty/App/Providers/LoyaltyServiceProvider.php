<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Providers;

use App\Jobs\Tenancy\FanOutTenantsJob;
use Illuminate\Console\Scheduling\Schedule;
use Modules\Loyalty\App\Contracts;
use Modules\Loyalty\App\Contracts\LoyaltyAccountRepositoryInterface;
use Modules\Loyalty\App\Contracts\LoyaltyLedgerRepositoryInterface;
use Modules\Loyalty\App\Contracts\LoyaltyOperationsRepositoryInterface;
use Modules\Loyalty\App\Contracts\LoyaltyProgramRepositoryInterface;
use Modules\Loyalty\App\Contracts\LoyaltyReservationRepositoryInterface;
use Modules\Loyalty\App\Jobs\ExpireLoyaltyPointsJob;
use Modules\Loyalty\App\Jobs\ExpireLoyaltyReservationsJob;
use Modules\Loyalty\App\Jobs\NotifyExpiringPointsJob;
use Modules\Loyalty\App\Jobs\NotifyLoyaltyRiskAlertsJob;
use Modules\Loyalty\App\Jobs\RecalculateLoyaltyTiersJob;
use Modules\Loyalty\App\Jobs\ReconcileLoyaltyBalancesJob;
use Modules\Loyalty\App\Jobs\ReconcileTenantOrderRewards;
use Modules\Loyalty\App\Repositories;
use Modules\Loyalty\App\Repositories\LoyaltyAccountRepository;
use Modules\Loyalty\App\Repositories\LoyaltyLedgerRepository;
use Modules\Loyalty\App\Repositories\LoyaltyOperationsRepository;
use Modules\Loyalty\App\Repositories\LoyaltyProgramRepository;
use Modules\Loyalty\App\Repositories\LoyaltyReservationRepository;
use Modules\Loyalty\App\Services;
use Nwidart\Modules\Support\ModuleServiceProvider;

class LoyaltyServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Loyalty';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'loyalty';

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
     * Register service, reporting and integration contracts.
     */
    public function register(): void
    {
        $this->app->bind(LoyaltyOperationsRepositoryInterface::class, LoyaltyOperationsRepository::class);
        $this->app->bind(LoyaltyAccountRepositoryInterface::class, LoyaltyAccountRepository::class);
        $this->app->bind(LoyaltyLedgerRepositoryInterface::class, LoyaltyLedgerRepository::class);
        $this->app->bind(LoyaltyProgramRepositoryInterface::class, LoyaltyProgramRepository::class);
        $this->app->bind(LoyaltyReservationRepositoryInterface::class, LoyaltyReservationRepository::class);
        parent::register();

        $this->app->bind(Contracts\PlatformLoyaltyRepositoryInterface::class, Repositories\PlatformLoyaltyRepository::class);

        // Controller-facing services
        $this->app->bind(Contracts\LoyaltyProgramServiceInterface::class, Services\LoyaltyProgramService::class);
        $this->app->bind(Contracts\LoyaltyAccountServiceInterface::class, Services\LoyaltyAccountService::class);
        $this->app->bind(Contracts\LoyaltyAdjustmentServiceInterface::class, Services\LoyaltyAdjustmentService::class);
        $this->app->bind(Contracts\LoyaltyReportingServiceInterface::class, Services\LoyaltyReportingService::class);

        // Internal services (not interface-bound by default; resolved by FQCN)
        $this->app->bind(Services\LoyaltyLedgerService::class, Services\LoyaltyLedgerService::class);

        // Producer-owned integration contracts — each maps to its owning service.
        // These are bound once the owning services exist; guarded with class_exists()
        // so the module loads even before every service is implemented.
        $integrationMap = [
            Contracts\LoyaltyCheckoutInterface::class => Services\LoyaltyRedemptionService::class,
            Contracts\LoyaltyEarningInterface::class => Services\LoyaltyEarningService::class,
            Contracts\LoyaltyRefundInterface::class => Services\LoyaltyRefundService::class,
            Contracts\LoyaltyAllocationInterface::class => Services\LoyaltyRedemptionAllocationService::class,
            Contracts\OrderRewardReconciliationInterface::class => Services\OrderRewardReconciliationService::class,
            Contracts\OrderRewardRepositoryInterface::class => Repositories\OrderRewardRepository::class,
        ];
        foreach ($integrationMap as $contract => $concrete) {
            if (class_exists($concrete)) {
                $this->app->bind($contract, $concrete);
            }
        }
    }

    /**
     * Merge ACL catalogs into the global acl / tenant-acl configs.
     */
    protected function registerConfig(): void
    {
        parent::registerConfig();
        $this->mergeConfigFrom(module_path($this->name, 'config/acl.php'), 'acl');
        $this->mergeConfigFrom(module_path($this->name, 'config/tenant_acl.php'), 'tenant-acl');
    }

    /**
     * Tenant-timezone scheduled work. Every job is bounded, idempotent, and
     * prevents overlap; reconciliation dispatches per-tenant so each tenant
     * observes its own timezone within its dispatched job.
     */
    protected function configureSchedules(Schedule $schedule): void
    {
        $expiryQueue = (string) config('loyalty.queues.expiry', 'maintenance');
        $reminderQueue = (string) config('loyalty.queues.reminders', 'default');
        $tiersQueue = (string) config('loyalty.queues.tiers', 'default');
        $reconQueue = (string) config('loyalty.queues.reconciliation', 'maintenance');

        $schedule->job(new FanOutTenantsJob(ExpireLoyaltyReservationsJob::class, childQueue: $expiryQueue), 'maintenance')
            ->everyFiveMinutes()->withoutOverlapping();
        $schedule->job(new FanOutTenantsJob(ExpireLoyaltyPointsJob::class, childQueue: $expiryQueue), 'maintenance')
            ->hourly()->withoutOverlapping();
        $schedule->job(new FanOutTenantsJob(NotifyExpiringPointsJob::class, childQueue: $reminderQueue), 'maintenance')
            ->dailyAt('06:00')->withoutOverlapping();
        $schedule->job(new FanOutTenantsJob(RecalculateLoyaltyTiersJob::class, childQueue: $tiersQueue), 'maintenance')
            ->dailyAt('01:00')->withoutOverlapping();
        $schedule->job(new FanOutTenantsJob(NotifyLoyaltyRiskAlertsJob::class, childQueue: $reminderQueue), 'maintenance')
            ->everyFiveMinutes()->withoutOverlapping();
        $schedule->job(new FanOutTenantsJob(ReconcileTenantOrderRewards::class, childQueue: $reconQueue), 'maintenance')
            ->everyFiveMinutes()->withoutOverlapping();
        $schedule->job(new FanOutTenantsJob(ReconcileLoyaltyBalancesJob::class, childQueue: $reconQueue), 'maintenance')
            ->dailyAt('02:30')->withoutOverlapping();
    }
}
