<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Notifications;

use Illuminate\Notifications\Notification;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\Webhook\App\Models\TenantWebhookDelivery;

final class WebhookDeliveryExhaustedNotification extends Notification
{
    public function __construct(private readonly int $webhookId, private readonly string $deliveryId) {}

    public static function record(TenantWebhookDelivery $delivery): void
    {
        TenantAdmin::query()->where('tenant_id', $delivery->tenant_id)->each(
            fn (TenantAdmin $admin) => $admin->notifyNow(new self((int) $delivery->tenant_webhook_id, $delivery->public_id)),
        );
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'webhook.delivery_exhausted',
            'webhook_id' => $this->webhookId,
            'delivery_id' => $this->deliveryId,
            'message' => __('webhook::app.notifications.delivery-exhausted'),
        ];
    }
}
