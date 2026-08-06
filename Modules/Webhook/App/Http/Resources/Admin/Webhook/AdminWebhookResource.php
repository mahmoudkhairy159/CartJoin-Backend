<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Http\Resources\Admin\Webhook;

use Illuminate\Http\Request;
use Modules\Webhook\App\Http\Resources\Tenant\Webhook\TenantWebhookResource;

final class AdminWebhookResource extends TenantWebhookResource
{
    public function toArray(Request $request): array
    {
        return ['tenant_id' => (int) $this->tenant_id] + parent::toArray($request) + [
            'blocked_at' => $this->blocked_at?->toIso8601String(),
            'blocked_by_admin_id' => $this->blocked_by_admin_id,
        ];
    }
}
