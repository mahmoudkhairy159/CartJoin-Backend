<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Core\App\Services\ReferenceDataCache;
use Modules\Subscription\App\Console\ProcessSubscriptionCyclesCommand;
use Modules\Subscription\App\Contracts\ApplicationCorrectionInterface;
use Modules\Subscription\App\Contracts\ApplicationCorrectionRepositoryInterface;
use Modules\Subscription\App\Contracts\AutomaticSubscriptionRenewalInterface;
use Modules\Subscription\App\Contracts\BillingNoticeRepositoryInterface;
use Modules\Subscription\App\Contracts\BillingNoticeServiceInterface;
use Modules\Subscription\App\Contracts\BillingNoticeSettingsServiceInterface;
use Modules\Subscription\App\Contracts\BillingPaymentAdapterInterface;
use Modules\Subscription\App\Contracts\EntitlementServiceInterface;
use Modules\Subscription\App\Contracts\LiveSubscriptionPaymentInterface;
use Modules\Subscription\App\Contracts\MerchantApplicationDocumentRepositoryInterface;
use Modules\Subscription\App\Contracts\MerchantApplicationDocumentsInterface;
use Modules\Subscription\App\Contracts\MerchantApplicationLifecycleReadInterface;
use Modules\Subscription\App\Contracts\MerchantApplicationLifecycleRepositoryInterface;
use Modules\Subscription\App\Contracts\MerchantApplicationRepositoryInterface;
use Modules\Subscription\App\Contracts\MerchantBillingLifecycleReadInterface;
use Modules\Subscription\App\Contracts\MerchantBillingLifecycleRepositoryInterface;
use Modules\Subscription\App\Contracts\MerchantBillingLifecycleWriteInterface;
use Modules\Subscription\App\Contracts\MerchantOnboardingServiceInterface;
use Modules\Subscription\App\Contracts\MerchantOwnerSetupRepositoryInterface;
use Modules\Subscription\App\Contracts\MerchantOwnerSetupServiceInterface;
use Modules\Subscription\App\Contracts\SubscriptionBillingRepositoryInterface;
use Modules\Subscription\App\Contracts\SubscriptionCapacityPacksInterface;
use Modules\Subscription\App\Contracts\SubscriptionFinanceRepositoryInterface;
use Modules\Subscription\App\Contracts\SubscriptionFinanceReviewInterface;
use Modules\Subscription\App\Contracts\SubscriptionPaymentSessionRepositoryInterface;
use Modules\Subscription\App\Contracts\SubscriptionRepositoryInterface;
use Modules\Subscription\App\Contracts\SubscriptionServiceInterface;
use Modules\Subscription\App\Listeners\MerchantBillingLifecycleDeletionListener;
use Modules\Subscription\App\Models\SubscriptionAuditEntry;
use Modules\Subscription\App\Models\SubscriptionPlan;
use Modules\Subscription\App\Models\SubscriptionPlanTranslation;
use Modules\Subscription\App\Observers\BillingNoticeRecipientObserver;
use Modules\Subscription\App\Observers\SubscriptionAuditObserver;
use Modules\Subscription\App\Repositories\BillingNoticeRepository;
use Modules\Subscription\App\Repositories\MerchantApplicationLifecycleRepository;
use Modules\Subscription\App\Repositories\MerchantApplicationRepository;
use Modules\Subscription\App\Repositories\MerchantBillingLifecycleRepository;
use Modules\Subscription\App\Repositories\MerchantOwnerSetupRepository;
use Modules\Subscription\App\Repositories\SubscriptionFinanceRepository;
use Modules\Subscription\App\Repositories\SubscriptionPaymentSessionRepository;
use Modules\Subscription\App\Repositories\SubscriptionRepository;
use Modules\Subscription\App\Services\ApplicationCorrectionService;
use Modules\Subscription\App\Services\AutomaticSubscriptionRenewal;
use Modules\Subscription\App\Services\BillingNoticeService;
use Modules\Subscription\App\Services\BillingNoticeSettingsService;
use Modules\Subscription\App\Services\EntitlementService;
use Modules\Subscription\App\Services\MerchantApplicationDocuments;
use Modules\Subscription\App\Services\MerchantApplicationLifecycleService;
use Modules\Subscription\App\Services\MerchantBillingLifecycleService;
use Modules\Subscription\App\Services\MerchantOnboardingService;
use Modules\Subscription\App\Services\MerchantOwnerSetupService;
use Modules\Subscription\App\Services\PaymobSubscriptionPayment;
use Modules\Subscription\App\Services\SubscriptionCapacityPacks;
use Modules\Subscription\App\Services\SubscriptionFinanceReview;
use Modules\Subscription\App\Services\SubscriptionService;
use Modules\Subscription\App\Services\TestBillingPaymentAdapter;
use Modules\Tenant\App\Events\MerchantScopeDeleted;
use Modules\Tenant\App\Events\MerchantScopeDeleting;
use Modules\TenantAdmin\App\Models\TenantAdmin;

final class SubscriptionServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AutomaticSubscriptionRenewalInterface::class, AutomaticSubscriptionRenewal::class);
        $this->app->bind(MerchantApplicationDocumentsInterface::class, MerchantApplicationDocuments::class);
        $this->app->bind(SubscriptionCapacityPacksInterface::class, SubscriptionCapacityPacks::class);
        $this->app->bind(SubscriptionFinanceReviewInterface::class, SubscriptionFinanceReview::class);
        $this->app->bind(BillingNoticeRepositoryInterface::class, BillingNoticeRepository::class);
        $this->app->bind(SubscriptionRepositoryInterface::class, SubscriptionRepository::class);
        $this->app->bind(MerchantApplicationRepositoryInterface::class, MerchantApplicationRepository::class);
        $this->app->bind(MerchantOwnerSetupRepositoryInterface::class, MerchantOwnerSetupRepository::class);
        $this->app->bind(MerchantApplicationLifecycleRepositoryInterface::class, MerchantApplicationLifecycleRepository::class);
        $this->app->bind(MerchantApplicationLifecycleReadInterface::class, MerchantApplicationLifecycleService::class);
        $this->app->bind(MerchantBillingLifecycleRepositoryInterface::class, MerchantBillingLifecycleRepository::class);
        $this->app->bind(MerchantBillingLifecycleReadInterface::class, MerchantBillingLifecycleService::class);
        $this->app->bind(MerchantBillingLifecycleWriteInterface::class, MerchantBillingLifecycleService::class);
        $this->app->singleton(MerchantBillingLifecycleDeletionListener::class);
        $this->app->bind(MerchantApplicationDocumentRepositoryInterface::class, MerchantApplicationRepository::class);
        $this->app->bind(SubscriptionBillingRepositoryInterface::class, SubscriptionRepository::class);
        $this->app->bind(SubscriptionPaymentSessionRepositoryInterface::class, SubscriptionPaymentSessionRepository::class);
        $this->app->bind(SubscriptionFinanceRepositoryInterface::class, SubscriptionFinanceRepository::class);
        $this->app->bind(SubscriptionServiceInterface::class, SubscriptionService::class);
        $this->app->bind(BillingNoticeServiceInterface::class, BillingNoticeService::class);
        $this->app->bind(BillingNoticeSettingsServiceInterface::class, BillingNoticeSettingsService::class);
        $this->app->bind(EntitlementServiceInterface::class, EntitlementService::class);
        $this->app->bind(BillingPaymentAdapterInterface::class, TestBillingPaymentAdapter::class);
        $this->app->bind(LiveSubscriptionPaymentInterface::class, PaymobSubscriptionPayment::class);
        $this->app->bind(MerchantOnboardingServiceInterface::class, MerchantOnboardingService::class);
        $this->app->bind(ApplicationCorrectionInterface::class, ApplicationCorrectionService::class);
        $this->app->bind(ApplicationCorrectionRepositoryInterface::class, MerchantApplicationRepository::class);
        $this->app->bind(MerchantOwnerSetupServiceInterface::class, MerchantOwnerSetupService::class);
        $this->mergeConfigFrom(module_path('Subscription', 'config/config.php'), 'subscription');
        $this->mergeConfigFrom(module_path('Subscription', 'config/acl.php'), 'acl');
        $this->mergeConfigFrom(module_path('Subscription', 'config/tenant_acl.php'), 'tenant-acl');
    }

    public function boot(): void
    {
        $cache = $this->app->make(ReferenceDataCache::class);
        $cache->observe(SubscriptionPlan::class, 'public-plans');
        $cache->observe(SubscriptionPlanTranslation::class, 'public-plans');
        SubscriptionAuditEntry::observe(SubscriptionAuditObserver::class);
        Event::listen(MerchantScopeDeleting::class, [MerchantBillingLifecycleDeletionListener::class, 'deleting']);
        Event::listen(MerchantScopeDeleted::class, [MerchantBillingLifecycleDeletionListener::class, 'deleted']);
        TenantAdmin::observe(BillingNoticeRecipientObserver::class);
        $this->loadMigrationsFrom(module_path('Subscription', 'Database/migrations'));
        $this->loadTranslationsFrom(module_path('Subscription', 'lang'), 'subscription');
        foreach (['admin-api', 'tenant-api', 'platform-api'] as $surface) {
            $this->loadRoutesFrom(module_path('Subscription', 'routes/'.$surface.'.php'));
        }
        $this->commands([ProcessSubscriptionCyclesCommand::class]);
        $this->app->booted(function (): void {
            $schedule = $this->app->make(Schedule::class);
            $schedule->call(fn () => $this->app->make(MerchantApplicationDocuments::class)->purgeExpired())
                ->name('subscriptions:purge-application-documents')->hourly()->onOneServer()->withoutOverlapping();
            $schedule->call(fn () => $this->app->make(AutomaticSubscriptionRenewal::class)->dispatchDue())
                ->name('subscriptions:automatic-renewal')->everyFifteenMinutes()->onOneServer()->withoutOverlapping();
            $schedule->command('subscriptions:process-cycles')->everyFiveMinutes()->onOneServer()->withoutOverlapping();
            $schedule->call(fn () => $this->app->make(LiveSubscriptionPaymentInterface::class)->retryObservations())
                ->name('subscriptions:retry-provider-observations')->everyFiveMinutes()->onOneServer()->withoutOverlapping();
            $schedule->call(fn () => $this->app->make(BillingNoticeServiceInterface::class)->retryPending())
                ->name('subscriptions:retry-notices')->hourly()->onOneServer()->withoutOverlapping();
            $schedule->call(fn () => $this->app->make(BillingNoticeServiceInterface::class)->processReminders())
                ->name('subscriptions:reminders')->hourly()->onOneServer()->withoutOverlapping();
        });
    }
}
