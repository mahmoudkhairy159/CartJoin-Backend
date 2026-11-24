<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

final class WebhookSubscriptionDisabledNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly int $webhookId) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'webhook.subscription_disabled',
            'webhook_id' => $this->webhookId,
            'message' => __('webhook::app.notifications.disabled'),
        ];
    }
}
