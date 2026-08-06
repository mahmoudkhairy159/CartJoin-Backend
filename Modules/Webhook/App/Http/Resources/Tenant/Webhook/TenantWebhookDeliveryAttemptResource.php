<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Http\Resources\Tenant\Webhook;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TenantWebhookDeliveryAttemptResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'attempt_number' => (int) $this->attempt_number,
            'trigger' => $this->trigger?->name,
            'requested_by_type' => $this->requested_by_type,
            'requested_by_id' => $this->requested_by_id,
            'http_status_code' => $this->http_status_code,
            'response_body' => $this->response_body,
            'error' => $this->error,
            'started_at' => $this->started_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
        ];
    }
}
