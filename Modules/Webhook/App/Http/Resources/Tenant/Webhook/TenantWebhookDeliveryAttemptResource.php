<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Http\Resources\Tenant\Webhook;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Webhook\App\Support\WebhookDiagnostics;

class TenantWebhookDeliveryAttemptResource extends JsonResource
{
    public function responseSummary(): ?string
    {
        if (! WebhookDiagnostics::retainsResponse($this->response_size, $this->completed_at)) {
            return null;
        }

        return __('webhook::app.response-summary', ['status' => $this->http_status_code, 'bytes' => $this->response_size]);
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'attempt_number' => (int) $this->attempt_number,
            'trigger' => $this->trigger?->name,
            'requested_by_type' => $this->requested_by_type,
            'requested_by_id' => $this->requested_by_id,
            'http_status_code' => $this->http_status_code,
            'destination_origin' => $this->destination_origin,
            'duration_ms' => $this->duration_ms,
            'failure_code' => $this->failure_code,
            'response_body' => $this->when(WebhookDiagnostics::mayView($request), fn () => $this->responseSummary()),
            'error' => WebhookDiagnostics::safeError($this->error),
            'signed_at' => $this->signed_at?->toIso8601String(),
            'signing_key_version' => $this->signing_key_version,
            'started_at' => $this->started_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
        ];
    }
}
