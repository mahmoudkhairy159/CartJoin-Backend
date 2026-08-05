<?php

namespace Modules\GiftCard\App\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Modules\GiftCard\App\Console\Commands\MigrateLegacyGiftCardsCommand;
use Modules\GiftCard\App\Contracts\GiftCardPolicyRepositoryInterface;
use Modules\GiftCard\App\Contracts\GiftCardRepositoryInterface;
use Modules\GiftCard\App\Contracts\GiftCardReservationRepositoryInterface;
use Modules\GiftCard\App\Contracts\GiftCardTransactionRepositoryInterface;
use Modules\GiftCard\App\Contracts\GiftCardServiceInterface;
use Modules\GiftCard\App\Contracts\GiftCardCheckoutInterface;
use Modules\GiftCard\App\Contracts\OrderGiftCardRedemptionRepositoryInterface;
use Modules\GiftCard\App\Repositories\GiftCardPolicyRepository;
use Modules\GiftCard\App\Repositories\GiftCardRepository;
use Modules\GiftCard\App\Repositories\GiftCardReservationRepository;
use Modules\GiftCard\App\Repositories\GiftCardTransactionRepository;
use Modules\GiftCard\App\Repositories\OrderGiftCardRedemptionRepository;
use Modules\GiftCard\App\Services\GiftCardService;
use Modules\GiftCard\App\Jobs\ExpireGiftCardReservationsJob;
use Modules\GiftCard\App\Jobs\ExpireGiftCardsJob;
use Modules\GiftCard\App\Jobs\ReconcileGiftCardsJob;
use Modules\GiftCard\App\Models\GiftCard;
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
        parent::register();
        $this->app->bind(GiftCardRepositoryInterface::class, GiftCardRepository::class);
        $this->app->bind(GiftCardTransactionRepositoryInterface::class, GiftCardTransactionRepository::class);
        $this->app->bind(GiftCardReservationRepositoryInterface::class, GiftCardReservationRepository::class);
        $this->app->bind(GiftCardPolicyRepositoryInterface::class, GiftCardPolicyRepository::class);
        $this->app->bind(OrderGiftCardRedemptionRepositoryInterface::class, OrderGiftCardRedemptionRepository::class);
        $this->app->bind(GiftCardServiceInterface::class, GiftCardService::class);
        $this->app->bind(GiftCardCheckoutInterface::class, GiftCardService::class);
    }

    protected function registerConfig(): void
    {
        parent::registerConfig();
        $this->mergeConfigFrom(module_path($this->name, 'config/acl.php'), 'acl');
        $this->mergeConfigFrom(module_path($this->name, 'config/tenant_acl.php'), 'tenant-acl');
    }

    /**
     * Define module schedules.
     *
     * @param  $schedule
     */
    protected function configureSchedules(Schedule $schedule): void
    {
        $schedule->job(new ExpireGiftCardReservationsJob, 'maintenance')->everyFiveMinutes()->withoutOverlapping();
        $schedule->job(new ExpireGiftCardsJob, 'maintenance')->hourly()->withoutOverlapping();
        $schedule->call(fn () => GiftCard::query()->distinct()->pluck('tenant_id')->each(fn ($tenantId) => ReconcileGiftCardsJob::dispatch((int) $tenantId)))->dailyAt('02:30')->name('gift-card-reconciliation')->withoutOverlapping();
    }
}
