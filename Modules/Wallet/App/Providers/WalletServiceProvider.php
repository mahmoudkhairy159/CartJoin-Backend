<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Providers;

use App\Jobs\Tenancy\FanOutTenantsJob;
use Illuminate\Console\Scheduling\Schedule;
use Modules\Core\App\Services\ReferenceDataCache;
use Modules\Tenant\App\Models\Tenant;
use Modules\Wallet\App\Contracts;
use Modules\Wallet\App\Jobs\ExpireWalletHoldsJob;
use Modules\Wallet\App\Jobs\GenerateWalletLiabilitySnapshotJob;
use Modules\Wallet\App\Jobs\ReconcileWalletAccountsJob;
use Modules\Wallet\App\Jobs\ReconcileWalletCashbackJob;
use Modules\Wallet\App\Jobs\ResumeWalletMaintenance;
use Modules\Wallet\App\Models\WalletLedgerEntry;
use Modules\Wallet\App\Repositories;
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

    public function boot(): void
    {
        parent::boot();

        $cache = $this->app->make(ReferenceDataCache::class);
        WalletLedgerEntry::created(static function (WalletLedgerEntry $entry) use ($cache): void {
            // Today is always queried live. A backdated entry changes a cached day.
            if ($entry->created_at?->lt(today())) {
                $cache->invalidate('wallet-ledger-history', (int) $entry->tenant_id);
                $cache->invalidate('wallet-ledger-history', null);
            }
        });
        Tenant::deleted(static fn () => $cache->invalidate('wallet-ledger-history', null));
    }

    public function register(): void
    {
        parent::register();

        // Controller-facing services â€” bound to interfaces.
        $this->app->bind(Contracts\WalletAccountServiceInterface::class, Services\WalletAccountService::class);
        $this->app->bind(Contracts\WalletAdjustmentServiceInterface::class, Services\WalletAdjustmentService::class);
        $this->app->bind(Contracts\WalletReportingServiceInterface::class, Services\WalletReportingService::class);
        $this->app->bind(Contracts\WalletAdjustmentRequestRepositoryInterface::class, Repositories\WalletAdjustmentRequestRepository::class);
        $this->app->bind(Contracts\WalletReconciliationCaseRepositoryInterface::class, Repositories\WalletReconciliationCaseRepository::class);
        $this->app->bind(Contracts\WalletLedgerEntryRepositoryInterface::class, Repositories\WalletLedgerEntryRepository::class);
        $this->app->bind(Contracts\WalletAccountRepositoryInterface::class, Repositories\WalletAccountRepository::class);
        $this->app->bind(Contracts\WalletOverviewRepositoryInterface::class, Repositories\WalletOverviewRepository::class);
        $this->app->bind(Contracts\WalletOverviewServiceInterface::class, Services\WalletOverviewService::class);

        // Internal services â€” resolved by FQCN, not interface-bound.
        $this->app->bind(Services\WalletLedgerService::class, Services\WalletLedgerService::class);
        $this->app->bind(Services\WalletAuditService::class, Services\WalletAuditService::class);

        // Producer-owned integration contracts â€” each maps to its owning service.
        $integrationMap = [
            Contracts\WalletCaptureRecoveryInterface::class => Services\WalletCheckoutService::class,
            Contracts\WalletCashbackInterface::class => Services\WalletCashbackService::class,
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

        $schedule->job(new FanOutTenantsJob(ResumeWalletMaintenance::class, childQueue: $reconQueue), 'maintenance')->everyFiveMinutes()->name('wallet.resume-maintenance')->withoutOverlapping();
        $schedule->job(new FanOutTenantsJob(ReconcileWalletCashbackJob::class, childQueue: 'maintenance'), 'maintenance')->everyFiveMinutes()->name('wallet.reconcile-cashback')->withoutOverlapping();
        $schedule->job(new FanOutTenantsJob(ExpireWalletHoldsJob::class, childQueue: $expiryQueue), 'maintenance')->everyFiveMinutes()->name('wallet.expire-holds')->withoutOverlapping();
        $schedule->job(new FanOutTenantsJob(ReconcileWalletAccountsJob::class, childQueue: $reconQueue), 'maintenance')->dailyAt('02:45')->name('wallet.reconcile-accounts')->withoutOverlapping();
        $schedule->job(new FanOutTenantsJob(GenerateWalletLiabilitySnapshotJob::class, childQueue: $liabilityQueue), 'maintenance')->dailyAt('03:15')->name('wallet.liability-snapshot')->withoutOverlapping();
    }
}
