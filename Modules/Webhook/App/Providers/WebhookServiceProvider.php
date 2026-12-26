<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Providers;

use App\Jobs\Tenancy\FanOutTenantsJob;
use Illuminate\Console\Scheduling\Schedule;
use Modules\Webhook\App\Contracts\TenantWebhookDeliveryRepositoryInterface;
use Modules\Webhook\App\Contracts\TenantWebhookEventRepositoryInterface;
use Modules\Webhook\App\Contracts\TenantWebhookReplayRequestRepositoryInterface;
use Modules\Webhook\App\Contracts\TenantWebhookRepositoryInterface;
use Modules\Webhook\App\Contracts\WebhookDispatcherServiceInterface;
use Modules\Webhook\App\Contracts\WebhookPublicationInterface;
use Modules\Webhook\App\Contracts\WebhookRetentionRepositoryInterface;
use Modules\Webhook\App\Contracts\WebhookServiceInterface;
use Modules\Webhook\App\Jobs\PruneWebhookDataJob;
use Modules\Webhook\App\Jobs\RetryFailedWebhookDeliveriesJob;
use Modules\Webhook\App\Repositories\TenantWebhookDeliveryRepository;
use Modules\Webhook\App\Repositories\TenantWebhookEventRepository;
use Modules\Webhook\App\Repositories\TenantWebhookReplayRequestRepository;
use Modules\Webhook\App\Repositories\TenantWebhookRepository;
use Modules\Webhook\App\Repositories\WebhookRetentionRepository;
use Modules\Webhook\App\Services\WebhookDispatcherService;
use Modules\Webhook\App\Services\WebhookPublicationService;
use Modules\Webhook\App\Services\WebhookService;
use Nwidart\Modules\Support\ModuleServiceProvider;

final class WebhookServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Webhook';

    protected string $nameLower = 'webhook';

    protected array $providers = [EventServiceProvider::class, RouteServiceProvider::class];

    public function register(): void
    {
        $this->app->bind(TenantWebhookDeliveryRepositoryInterface::class, TenantWebhookDeliveryRepository::class);
        $this->app->bind(TenantWebhookReplayRequestRepositoryInterface::class, TenantWebhookReplayRequestRepository::class);
        $this->app->bind(TenantWebhookRepositoryInterface::class, TenantWebhookRepository::class);
        $this->app->bind(TenantWebhookEventRepositoryInterface::class, TenantWebhookEventRepository::class);
        parent::register();
        $this->app->bind(WebhookServiceInterface::class, WebhookService::class);
        $this->app->bind(WebhookRetentionRepositoryInterface::class, WebhookRetentionRepository::class);
        $this->app->bind(WebhookPublicationInterface::class, WebhookPublicationService::class);
        $this->app->bind(WebhookDispatcherServiceInterface::class, WebhookDispatcherService::class);
    }

    public function boot(): void
    {
        parent::boot();
        $this->loadMigrationsFrom(module_path($this->name, 'Database/migrations'));
    }

    protected function registerConfig(): void
    {
        parent::registerConfig();
        $this->mergeConfigFrom(module_path($this->name, 'config/acl.php'), 'acl');
        $this->mergeConfigFrom(module_path($this->name, 'config/tenant_acl.php'), 'tenant-acl');
    }

    protected function configureSchedules(Schedule $schedule): void
    {
        $schedule->job(
            new FanOutTenantsJob(RetryFailedWebhookDeliveriesJob::class, childQueue: (string) config('webhook.maintenance_queue', 'maintenance')),
            'maintenance',
        )
            ->everyFiveMinutes()
            ->name('retry-outbound-webhook-deliveries')
            ->withoutOverlapping();

        $schedule->job(new PruneWebhookDataJob, 'maintenance')
            ->daily()->name('prune-outbound-webhook-data')->withoutOverlapping();
    }
}
