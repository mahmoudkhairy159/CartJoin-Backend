<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Providers;

use App\Jobs\Tenancy\FanOutTenantsJob;
use Illuminate\Console\Scheduling\Schedule;
use Modules\GiftCard\App\Console\Commands\MigrateLegacyGiftCardsCommand;
use Modules\GiftCard\App\Console\Commands\ScrubLegacyGiftCardCodesCommand;
use Modules\GiftCard\App\Contracts\GiftCardCartRepositoryInterface;
use Modules\GiftCard\App\Contracts\GiftCardCheckoutInterface;
use Modules\GiftCard\App\Contracts\GiftCardDeliveryInterface;
use Modules\GiftCard\App\Contracts\GiftCardDeliveryRepositoryInterface;
use Modules\GiftCard\App\Contracts\GiftCardEvidenceRepositoryInterface;
use Modules\GiftCard\App\Contracts\GiftCardOperationsInterface;
use Modules\GiftCard\App\Contracts\GiftCardOperationsRepositoryInterface;
use Modules\GiftCard\App\Contracts\GiftCardPolicyRepositoryInterface;
use Modules\GiftCard\App\Contracts\GiftCardPolicyServiceInterface;
use Modules\GiftCard\App\Contracts\GiftCardPurchaseInterface;
use Modules\GiftCard\App\Contracts\GiftCardPurchaseRepositoryInterface;
use Modules\GiftCard\App\Contracts\GiftCardRepositoryInterface;
use Modules\GiftCard\App\Contracts\GiftCardReservationRepositoryInterface;
use Modules\GiftCard\App\Contracts\GiftCardSecurityRepositoryInterface;
use Modules\GiftCard\App\Contracts\GiftCardServiceInterface;
use Modules\GiftCard\App\Contracts\GiftCardStaffApprovalRepositoryInterface;
use Modules\GiftCard\App\Contracts\GiftCardStaffServiceInterface;
use Modules\GiftCard\App\Contracts\GiftCardTransactionRepositoryInterface;
use Modules\GiftCard\App\Contracts\OrderGiftCardRedemptionRepositoryInterface;
use Modules\GiftCard\App\Jobs\ExpireGiftCardReservationsJob;
use Modules\GiftCard\App\Jobs\ExpireGiftCardsJob;
use Modules\GiftCard\App\Jobs\QueueGiftCardDeliveriesJob;
use Modules\GiftCard\App\Jobs\ReconcileGiftCardsJob;
use Modules\GiftCard\App\Jobs\RecoverGiftCardPurchasesJob;
use Modules\GiftCard\App\Jobs\ReviewGiftCardSecurityJob;
use Modules\GiftCard\App\Repositories\GiftCardCartRepository;
use Modules\GiftCard\App\Repositories\GiftCardDeliveryRepository;
use Modules\GiftCard\App\Repositories\GiftCardEvidenceRepository;
use Modules\GiftCard\App\Repositories\GiftCardOperationsRepository;
use Modules\GiftCard\App\Repositories\GiftCardPolicyRepository;
use Modules\GiftCard\App\Repositories\GiftCardPurchaseRepository;
use Modules\GiftCard\App\Repositories\GiftCardRepository;
use Modules\GiftCard\App\Repositories\GiftCardReservationRepository;
use Modules\GiftCard\App\Repositories\GiftCardSecurityRepository;
use Modules\GiftCard\App\Repositories\GiftCardStaffApprovalRepository;
use Modules\GiftCard\App\Repositories\GiftCardTransactionRepository;
use Modules\GiftCard\App\Repositories\OrderGiftCardRedemptionRepository;
use Modules\GiftCard\App\Services\GiftCardDeliveryService;
use Modules\GiftCard\App\Services\GiftCardOperationsService;
use Modules\GiftCard\App\Services\GiftCardPolicyService;
use Modules\GiftCard\App\Services\GiftCardPurchaseService;
use Modules\GiftCard\App\Services\GiftCardService;
use Modules\GiftCard\App\Services\GiftCardStaffService;
use Nwidart\Modules\Support\ModuleServiceProvider;

class GiftCardServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'GiftCard';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'giftcard';

    /**
     * Command classes to register.
     *
     * @var string[]
     */
    protected array $commands = [
        MigrateLegacyGiftCardsCommand::class,
        ScrubLegacyGiftCardCodesCommand::class,
    ];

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
        $this->app->bind(GiftCardPolicyServiceInterface::class, GiftCardPolicyService::class);
        parent::register();
        $this->app->bind(GiftCardCartRepositoryInterface::class, GiftCardCartRepository::class);
        $this->app->bind(GiftCardDeliveryRepositoryInterface::class, GiftCardDeliveryRepository::class);
        $this->app->bind(GiftCardPurchaseRepositoryInterface::class, GiftCardPurchaseRepository::class);
        $this->app->bind(GiftCardEvidenceRepositoryInterface::class, GiftCardEvidenceRepository::class);
        $this->app->bind(GiftCardOperationsRepositoryInterface::class, GiftCardOperationsRepository::class);
        $this->app->bind(GiftCardSecurityRepositoryInterface::class, GiftCardSecurityRepository::class);
        $this->app->bind(GiftCardStaffApprovalRepositoryInterface::class, GiftCardStaffApprovalRepository::class);
        $this->app->bind(GiftCardRepositoryInterface::class, GiftCardRepository::class);
        $this->app->bind(GiftCardTransactionRepositoryInterface::class, GiftCardTransactionRepository::class);
        $this->app->bind(GiftCardReservationRepositoryInterface::class, GiftCardReservationRepository::class);
        $this->app->bind(GiftCardPolicyRepositoryInterface::class, GiftCardPolicyRepository::class);
        $this->app->bind(OrderGiftCardRedemptionRepositoryInterface::class, OrderGiftCardRedemptionRepository::class);
        $this->app->bind(GiftCardServiceInterface::class, GiftCardService::class);
        $this->app->bind(GiftCardCheckoutInterface::class, GiftCardService::class);
        $this->app->bind(GiftCardOperationsInterface::class, GiftCardOperationsService::class);
        $this->app->bind(GiftCardDeliveryInterface::class, GiftCardDeliveryService::class);
        $this->app->bind(GiftCardPurchaseInterface::class, GiftCardPurchaseService::class);
        $this->app->bind(GiftCardStaffServiceInterface::class, GiftCardStaffService::class);
    }

    protected function registerConfig(): void
    {
        parent::registerConfig();
        $this->mergeConfigFrom(module_path($this->name, 'config/acl.php'), 'acl');
        $this->mergeConfigFrom(module_path($this->name, 'config/tenant_acl.php'), 'tenant-acl');
        $this->mergeConfigFrom(module_path($this->name, 'config/operations.php'), 'giftcard.operations');
    }

    /**
     * Define module schedules.
     */
    protected function configureSchedules(Schedule $schedule): void
    {
        $schedule->job(new FanOutTenantsJob(ExpireGiftCardReservationsJob::class))->everyFiveMinutes()->withoutOverlapping();
        $schedule->job(new FanOutTenantsJob(ExpireGiftCardsJob::class))->hourly()->withoutOverlapping();
        $schedule->job(new FanOutTenantsJob(ReconcileGiftCardsJob::class))->dailyAt('02:30')->name('gift-card-reconciliation')->withoutOverlapping();
        $schedule->job(new FanOutTenantsJob(ReviewGiftCardSecurityJob::class))->everyFiveMinutes()->name('gift-card-security-review')->withoutOverlapping();
        $schedule->job(new FanOutTenantsJob(QueueGiftCardDeliveriesJob::class))->everyFiveMinutes()->name('gift-card-delivery-recovery')->withoutOverlapping();
        $schedule->job(new FanOutTenantsJob(RecoverGiftCardPurchasesJob::class))->everyFiveMinutes()->name('gift-card-purchase-recovery')->withoutOverlapping();
    }
}
