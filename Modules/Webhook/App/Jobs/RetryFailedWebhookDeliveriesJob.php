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
use Modules\Notification\App\Contracts\NotificationServiceInterface;
use Modules\Notification\App\Support\NotificationCopy;
use Modules\TenantAdmin\App\Contracts\TenantAdminServiceInterface;
use Modules\Webhook\App\Models\TenantWebhook;
use Modules\Webhook\App\Services\WebhookRecoveryService;
use Modules\Webhook\App\Services\WebhookPublicationService;

final class RetryFailedWebhookDeliveriesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAwareJob;

    public function __construct(public readonly int $tenantId)
    {
        $this->onQueue('maintenance');
    }

    public function handle(WebhookRecoveryService $recovery, WebhookPublicationService $publication): void
    {
        $recovery->recover($this->tenantId);
        $publication->publishPending($this->tenantId);

        $cutoff = now()->subDays((int) config('webhook.disable_after_days', 3));
        $recent = now()->subDay();
        TenantWebhook::query()
            ->where('tenant_id', $this->tenantId)
            ->where('is_active', 1)
            ->whereNull('blocked_at')
            ->whereNull('disabled_at')
            ->where('failure_started_at', '<=', $cutoff)
            ->where('consecutive_failures', '>=', 2)
            ->where('last_triggered_at', '>=', $recent)
            ->chunkById(100, function ($webhooks) use ($cutoff, $recent): void {
                foreach ($webhooks as $candidate) {
                    DB::transaction(function () use ($candidate, $cutoff, $recent): void {
                        $webhook = TenantWebhook::query()->where('tenant_id', $this->tenantId)->lockForUpdate()->find($candidate->id);
                        if (! $webhook?->isDeliverable() || $webhook->disabled_at !== null
                            || $webhook->failure_started_at === null || $webhook->failure_started_at->isAfter($cutoff)
                            || $webhook->consecutive_failures < 2 || ! $webhook->last_triggered_at?->gte($recent)) {
                            return;
                        }
                        $webhook->update([
                            'is_active' => 0,
                            'disabled_at' => now(),
                            'destination_generation' => $webhook->destination_generation + 1,
                            'verified_generation' => $webhook->verified_generation === $webhook->destination_generation
                                ? $webhook->destination_generation + 1 : null,
                        ]);
                        $this->notifyDisabled($webhook);
                    });
                }
            });
    }

    private function notifyDisabled(TenantWebhook $webhook): void
    {
        $tenantId = (int) $webhook->tenant_id;
        $recipients = app(TenantAdminServiceInterface::class)->notificationRecipients($tenantId, 'webhooks.show');
        $notifications = app(NotificationServiceInterface::class);
        $translations = NotificationCopy::commerce('webhook_disabled', ['id' => $webhook->id]);
        foreach ($recipients as $admin) {
            $notifications->sendToUser($admin, '', '', ['database'], [
                '_notification_tenant_id' => $tenantId,
                '_notification_source_key' => "webhook:{$webhook->id}:disabled:{$webhook->destination_generation}",
                'type' => 'webhook_disabled',
                'webhook_id' => $webhook->id,
                'url' => '/webhooks/'.$webhook->id,
                'translations' => $translations,
            ]);
        }
    }
}
