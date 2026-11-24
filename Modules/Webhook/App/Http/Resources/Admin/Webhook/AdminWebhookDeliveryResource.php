<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Http\Resources\Admin\Webhook;

use Illuminate\Http\Request;
use Modules\Webhook\App\Http\Resources\Tenant\Webhook\TenantWebhookDeliveryResource;

final class AdminWebhookDeliveryResource extends TenantWebhookDeliveryResource
{
    public function toArray(Request $request): array
    {
        return [
            'tenant_id' => (int) $this->tenant_id,
            'webhook_id' => (int) $this->tenant_webhook_id,
            // TenantWebhook has no name column — its URL is the identity the
            // admin screens display instead of a bare webhook id. The webhook
            // relation is already eager-loaded on the admin queries, so this
            // adds no extra round trips.
            'webhook_url' => $this->whenLoaded('webhook', fn () => $this->webhook?->url_origin),
        ] + parent::toArray($request);
    }
}
