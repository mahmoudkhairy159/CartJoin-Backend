<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Modules\Loyalty\App\Contracts;
use Modules\Loyalty\App\Jobs\ExpireLoyaltyPointsJob;
use Modules\Loyalty\App\Jobs\ExpireLoyaltyReservationsJob;
use Modules\Loyalty\App\Jobs\NotifyExpiringPointsJob;
use Modules\Loyalty\App\Jobs\ReconcileLoyaltyBalancesJob;
use Modules\Loyalty\App\Jobs\RecalculateLoyaltyTiersJob;
use Modules\Loyalty\App\Repositories;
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
     * Register bindings + config merges. Repository/service contracts are bound
     * to their concrete implementations; integration contracts are satisfied by
     * their owning services so consumer modules never touch Loyalty models.
     */
    public function register(): void
    {
        parent::register();

        // Repositories
        $this->app->bind(Contracts\LoyaltyProgramRepositoryInterface::class, Repositories\LoyaltyProgramRepository::class);
        $this->app->bind(Contracts\LoyaltyAccountRepositoryInterface::class, Repositories\LoyaltyAccountRepository::class);
        $this->app->bind(Contracts\LoyaltyLedgerRepositoryInterface::class, Repositories\LoyaltyLedgerRepository::class);
        $this->app->bind(Contracts\LoyaltyReservationRepositoryInterface::class, Repositories\LoyaltyReservationRepository::class);
        $this->app->bind(Contracts\LoyaltyOperationsRepositoryInterface::class, Repositories\LoyaltyOperationsRepository::class);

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

        $schedule->job((new ExpireLoyaltyReservationsJob()), $expiryQueue)
            ->everyFiveMinutes()->withoutOverlapping();
        $schedule->job((new ExpireLoyaltyPointsJob()), $expiryQueue)
            ->hourly()->withoutOverlapping();
        $schedule->job((new NotifyExpiringPointsJob()), $reminderQueue)
            ->dailyAt('06:00')->withoutOverlapping();
        $schedule->job((new RecalculateLoyaltyTiersJob()), $tiersQueue)
            ->dailyAt('01:00')->withoutOverlapping();
        $schedule->job((new ReconcileLoyaltyBalancesJob()), $reconQueue)
            ->dailyAt('02:30')->withoutOverlapping();
    }
}
