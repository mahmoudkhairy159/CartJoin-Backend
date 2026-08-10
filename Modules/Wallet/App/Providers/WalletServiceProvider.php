<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Providers;

use App\Jobs\Tenancy\FanOutTenantsJob;
use Illuminate\Console\Scheduling\Schedule;
use Modules\Wallet\App\Contracts;
use Modules\Wallet\App\Jobs\ExpireWalletHoldsJob;
use Modules\Wallet\App\Jobs\GenerateWalletLiabilitySnapshotJob;
use Modules\Wallet\App\Jobs\ReconcileWalletAccountsJob;
use Modules\Wallet\App\Services;
use Nwidart\Modules\Support\ModuleServiceProvider;

/**
 * Wallet service provider (T042).
 *
 * Binds every service interface to its implementation, merges ACL catalogs
 * and translations, and registers the expiry/reconciliation/liability
 * schedules. No request-state singletons (Octane-safe).
 */
class WalletServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Wallet';

    protected string $nameLower = 'wallet';

    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    public function register(): void
    {
        parent::register();

        // Controller-facing services — bound to interfaces.
        $this->app->bind(Contracts\WalletAccountServiceInterface::class, Services\WalletAccountService::class);
        $this->app->bind(Contracts\WalletAdjustmentServiceInterface::class, Services\WalletAdjustmentService::class);
        $this->app->bind(Contracts\WalletReportingServiceInterface::class, Services\WalletReportingService::class);

        // Internal services — resolved by FQCN, not interface-bound.
        $this->app->bind(Services\WalletLedgerService::class, Services\WalletLedgerService::class);
        $this->app->bind(Services\WalletAuditService::class, Services\WalletAuditService::class);

        // Producer-owned integration contracts — each maps to its owning service.
        $integrationMap = [
            Contracts\WalletCheckoutInterface::class => Services\WalletCheckoutService::class,
            Contracts\WalletRefundInterface::class => Services\WalletRefundService::class,
            Contracts\WalletLedgerServiceInterface::class => Services\WalletLedgerService::class,
        ];
        foreach ($integrationMap as $contract => $concrete) {
            if (class_exists($concrete)) {
                $this->app->bind($contract, $concrete);
            }
        }
    }

    protected function registerConfig(): void
    {
        parent::registerConfig();
        $this->mergeConfigFrom(module_path($this->name, 'config/acl.php'), 'acl');
        $this->mergeConfigFrom(module_path($this->name, 'config/tenant_acl.php'), 'tenant-acl');
    }

    protected function configureSchedules(Schedule $schedule): void
    {
        $expiryQueue = (string) config('wallet.queues.expiry', 'maintenance');
        $reconQueue = (string) config('wallet.queues.reconciliation', 'maintenance');
        $liabilityQueue = (string) config('wallet.queues.liability', 'maintenance');

        $schedule->job(new FanOutTenantsJob(ExpireWalletHoldsJob::class, childQueue: $expiryQueue), 'maintenance')->everyFiveMinutes()->withoutOverlapping();
        $schedule->job(new FanOutTenantsJob(ReconcileWalletAccountsJob::class, childQueue: $reconQueue), 'maintenance')->dailyAt('02:45')->withoutOverlapping();
        $schedule->job(new FanOutTenantsJob(GenerateWalletLiabilitySnapshotJob::class, childQueue: $liabilityQueue), 'maintenance')->dailyAt('03:15')->withoutOverlapping();
    }
}
