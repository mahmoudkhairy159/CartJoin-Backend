<?php

declare(strict_types=1);

namespace Modules\Notification\App\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use Modules\Notification\App\Console\ReadTestSmsCommand;
use Modules\Notification\App\Contracts\CustomerMarketingConsentInterface;
use Modules\Notification\App\Contracts\CustomerMarketingConsentRepositoryInterface;
use Modules\Notification\App\Contracts\MarketingTestTransportInterface;
use Modules\Notification\App\Contracts\NotificationCampaignRepositoryInterface;
use Modules\Notification\App\Contracts\NotificationCampaignServiceInterface;
use Modules\Notification\App\Contracts\NotificationDeliveryRepositoryInterface;
use Modules\Notification\App\Contracts\NotificationMarketingServiceInterface;
use Modules\Notification\App\Contracts\NotificationPushEndpointInterface;
use Modules\Notification\App\Contracts\NotificationPushEndpointRepositoryInterface;
use Modules\Notification\App\Contracts\NotificationRepositoryInterface;
use Modules\Notification\App\Contracts\NotificationServiceInterface;
use Modules\Notification\App\Contracts\ReviewReminderTransportInterface;
use Modules\Notification\App\Contracts\SmsTransportInterface;
use Modules\Notification\App\Jobs\ExpireMarketingTestPayloads;
use Modules\Notification\App\Jobs\ReconcileNotificationDeliveries;
use Modules\Notification\App\Models\Notification;
use Modules\Notification\App\Repositories\CustomerMarketingConsentRepository;
use Modules\Notification\App\Repositories\NotificationCampaignRepository;
use Modules\Notification\App\Repositories\NotificationDeliveryRepository;
use Modules\Notification\App\Repositories\NotificationPushEndpointRepository;
use Modules\Notification\App\Repositories\NotificationRepository;
use Modules\Notification\App\Services\CustomerMarketingConsentService;
use Modules\Notification\App\Services\NotificationCampaignService;
use Modules\Notification\App\Services\NotificationMarketingService;
use Modules\Notification\App\Services\NotificationPushEndpointService;
use Modules\Notification\App\Services\NotificationService;
use Modules\Notification\App\Services\Transports\MarketingTestTransport;
use Modules\Notification\App\Services\Transports\ReviewReminderTestTransport;
use Modules\Notification\App\Services\Transports\TestSmsTransport;
use Modules\Notification\App\Services\Transports\UnavailableSmsTransport;
use Nwidart\Modules\Traits\PathNamespace;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class NotificationServiceProvider extends ServiceProvider
{
    use PathNamespace;

    protected string $name = 'Notification';

    protected string $nameLower = 'notification';

    /**
     * Boot the application events.
     */
    public function boot(): void
    {
        $this->registerCommands();
        $this->registerCommandSchedules();
        $this->registerTranslations();
        $this->registerConfig();
        $this->registerViews();
        $this->loadMigrationsFrom(module_path($this->name, 'Database/migrations'));
    }

    /**
     * Register the service provider.
     */
    public function register(): void
    {
        $this->app->bind(NotificationMarketingServiceInterface::class, NotificationMarketingService::class);
        $this->app->bind(CustomerMarketingConsentRepositoryInterface::class, CustomerMarketingConsentRepository::class);
        $this->app->bind(NotificationCampaignRepositoryInterface::class, NotificationCampaignRepository::class);
        $this->app->bind(NotificationRepositoryInterface::class, NotificationRepository::class);
        $this->app->bind(NotificationDeliveryRepositoryInterface::class, NotificationDeliveryRepository::class);
        $this->app->bind(NotificationPushEndpointRepositoryInterface::class, NotificationPushEndpointRepository::class);
        $this->app->bind(ReviewReminderTransportInterface::class, ReviewReminderTestTransport::class);
        $this->app->bind(MarketingTestTransportInterface::class, MarketingTestTransport::class);
        $this->app->bind(CustomerMarketingConsentInterface::class, CustomerMarketingConsentService::class);
        $this->app->bind(NotificationCampaignServiceInterface::class, NotificationCampaignService::class);
        $this->app->bind(NotificationPushEndpointInterface::class, NotificationPushEndpointService::class);
        $this->app->register(EventServiceProvider::class);
        $this->app->register(RouteServiceProvider::class);

        $this->app->bind(SmsTransportInterface::class, fn ($app) => config('notification.test_sms_enabled')
            ? $app->make(TestSmsTransport::class)
            : $app->make(UnavailableSmsTransport::class));

        // Only the Service is contract-bound; NotificationRepository is a
        // concrete CustomBaseRepository resolved directly, matching every
        // other module in the codebase.
        $this->app->bind(
            NotificationServiceInterface::class,
            NotificationService::class
        );
    }

    /**
     * Register commands in the format of Command::class
     */
    protected function registerCommands(): void
    {
        $this->commands([ReadTestSmsCommand::class]);
    }

    /**
     * Register command Schedules.
     */
    protected function registerCommandSchedules(): void
    {
        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->job(new ExpireMarketingTestPayloads)->hourly();
            $schedule->call(static fn () => app(NotificationCampaignServiceInterface::class)->advanceDue())
                ->name('notification-campaigns:advance')->everyMinute()->withoutOverlapping();
            $schedule->job(new ReconcileNotificationDeliveries, 'maintenance')->everyMinute()->onOneServer();
            $schedule->command('model:prune', ['--model' => [Notification::class]])
                ->daily()
                ->withoutOverlapping();
        });
    }

    /**
     * Register translations.
     */
    public function registerTranslations(): void
    {
        $langPath = resource_path('lang/modules/'.$this->nameLower);

        if (is_dir($langPath)) {
            $this->loadTranslationsFrom($langPath, $this->nameLower);
            $this->loadJsonTranslationsFrom($langPath);
        } else {
            $this->loadTranslationsFrom(module_path($this->name, 'lang'), $this->nameLower);
            $this->loadJsonTranslationsFrom(module_path($this->name, 'lang'));
        }
    }

    /**
     * Register config.
     */
    protected function registerConfig(): void
    {
        $this->mergeConfigFrom(module_path($this->name, 'config/tenant_acl.php'), 'tenant_acl');
        $configPath = module_path($this->name, config('modules.paths.generator.config.path'));

        if (is_dir($configPath)) {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($configPath));

            foreach ($iterator as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $config = str_replace($configPath.DIRECTORY_SEPARATOR, '', $file->getPathname());
                    $config_key = str_replace([DIRECTORY_SEPARATOR, '.php'], ['.', ''], $config);
                    $segments = explode('.', $this->nameLower.'.'.$config_key);

                    // Remove duplicated adjacent segments
                    $normalized = [];
                    foreach ($segments as $segment) {
                        if (end($normalized) !== $segment) {
                            $normalized[] = $segment;
                        }
                    }

                    $key = ($config === 'config.php') ? $this->nameLower : implode('.', $normalized);

                    $this->publishes([$file->getPathname() => config_path($config)], 'config');
                    $this->merge_config_from($file->getPathname(), $key);

                    $this->mergeConfigFrom(
                        module_path($this->name, 'config/acl.php'),
                        'acl'
                    );
                }
            }
        }
    }

    /**
     * Merge config from the given path recursively.
     */
    protected function merge_config_from(string $path, string $key): void
    {
        $existing = config($key, []);
        $module_config = require $path;

        config([$key => array_replace_recursive($existing, $module_config)]);
    }

    /**
     * Register views.
     */
    public function registerViews(): void
    {
        $viewPath = resource_path('views/modules/'.$this->nameLower);
        $sourcePath = module_path($this->name, 'resources/views');

        $this->publishes([$sourcePath => $viewPath], ['views', $this->nameLower.'-module-views']);

        $this->loadViewsFrom(array_merge($this->getPublishableViewPaths(), [$sourcePath]), $this->nameLower);

        Blade::componentNamespace(config('modules.namespace').'\\'.$this->name.'\\View\\Components', $this->nameLower);
    }

    /**
     * Get the services provided by the provider.
     */
    public function provides(): array
    {
        return [];
    }

    private function getPublishableViewPaths(): array
    {
        $paths = [];
        foreach (config('view.paths') as $path) {
            if (is_dir($path.'/modules/'.$this->nameLower)) {
                $paths[] = $path.'/modules/'.$this->nameLower;
            }
        }

        return $paths;
    }
}
