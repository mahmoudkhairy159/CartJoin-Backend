<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

final class WebhookSubscriptionDisabledNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly int $webhookId, private readonly string $url) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'webhook.subscription_disabled',
            'webhook_id' => $this->webhookId,
            'url' => $this->url,
            'message' => __('webhook::app.notifications.disabled'),
        ];
    }
}
