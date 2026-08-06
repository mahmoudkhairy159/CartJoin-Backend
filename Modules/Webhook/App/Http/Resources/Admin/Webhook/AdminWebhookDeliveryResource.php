<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Http\Resources\Admin\Webhook;

use Illuminate\Http\Request;
use Modules\Webhook\App\Http\Resources\Tenant\Webhook\TenantWebhookDeliveryResource;

final class AdminWebhookDeliveryResource extends TenantWebhookDeliveryResource
{
    public function toArray(Request $request): array
    {
        return ['tenant_id' => (int) $this->tenant_id, 'webhook_id' => (int) $this->tenant_webhook_id] + parent::toArray($request);
    }
}
