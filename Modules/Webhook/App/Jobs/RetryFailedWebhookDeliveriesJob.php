<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\Webhook\App\Enums\TenantWebhookDeliveryStatus;
use Modules\Webhook\App\Models\TenantWebhook;
use Modules\Webhook\App\Models\TenantWebhookDelivery;
use Modules\Webhook\App\Notifications\WebhookSubscriptionDisabledNotification;
use Modules\Webhook\App\Support\WebhookEventCatalog;

final class RetryFailedWebhookDeliveriesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAwareJob;

    public function __construct(public readonly int $tenantId)
    {
        $this->onQueue('maintenance');
    }

    public function handle(): void
    {
        TenantWebhookDelivery::query()
            ->whereIn('status', [TenantWebhookDeliveryStatus::FAILED->value, TenantWebhookDeliveryStatus::PENDING->value])
            ->where('attempt_count', '<', WebhookEventCatalog::MAX_AUTOMATIC_ATTEMPTS)
            ->whereNotNull('next_retry_at')
            ->where('next_retry_at', '<=', now())
            ->chunkById(100, function ($deliveries): void {
                foreach ($deliveries as $candidate) {
                    DB::transaction(function () use ($candidate): void {
                        $delivery = TenantWebhookDelivery::query()->lockForUpdate()->find($candidate->id);
                        if (! $delivery || $delivery->next_retry_at === null || $delivery->next_retry_at->isFuture()) {
                            return;
                        }
                        $delivery->update(['next_retry_at' => null, 'status' => TenantWebhookDeliveryStatus::PENDING]);
                        DB::afterCommit(fn () => DeliverWebhookJob::dispatch(
                            (int) $delivery->id,
                            tenantId: (int) $delivery->tenant_id,
                        )->onQueue('default'));
                    });
                }
            });

        TenantWebhook::query()
            ->where('is_active', 1)
            ->whereNull('blocked_at')
            ->whereNull('disabled_at')
            ->where('failure_started_at', '<=', now()->subDays(3))
            ->chunkById(100, function ($webhooks): void {
                foreach ($webhooks as $candidate) {
                    DB::transaction(function () use ($candidate): void {
                        $webhook = TenantWebhook::query()->lockForUpdate()->find($candidate->id);
                        if (! $webhook || $webhook->disabled_at !== null || $webhook->failure_started_at?->isAfter(now()->subDays(3))) {
                            return;
                        }
                        $webhook->update(['is_active' => 0, 'disabled_at' => now()]);
                        DB::afterCommit(function () use ($webhook): void {
                            TenantAdmin::query()->where('tenant_id', $webhook->tenant_id)->each(
                                fn (TenantAdmin $admin) => $admin->notify(new WebhookSubscriptionDisabledNotification($webhook->id, $webhook->url)),
                            );
                        });
                    });
                }
            });
    }
}
