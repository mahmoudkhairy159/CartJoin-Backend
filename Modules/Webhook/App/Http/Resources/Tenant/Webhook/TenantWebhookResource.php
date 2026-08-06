<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Http\Resources\Tenant\Webhook;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TenantWebhookResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'url' => $this->url,
            'events' => $this->events ?? [],
            'is_active' => (int) $this->is_active,
            'is_blocked' => $this->blocked_at !== null,
            'block_reason' => $this->block_reason,
            'consecutive_failures' => (int) $this->consecutive_failures,
            'failure_started_at' => $this->failure_started_at?->toIso8601String(),
            'disabled_at' => $this->disabled_at?->toIso8601String(),
            'secret_last_rotated_at' => $this->secret_last_rotated_at?->toIso8601String(),
            'last_triggered_at' => $this->last_triggered_at?->toIso8601String(),
            'last_status_code' => $this->last_status_code,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
