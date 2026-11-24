<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Http\Resources\Tenant\Webhook;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Webhook\App\Support\WebhookDiagnostics;

class TenantWebhookDeliveryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $retiredReview = $this->resource->isRetiredReviewPublication();
        $detail = $this->resource->relationLoaded('attempts');
        $showPayload = $detail && ! $retiredReview && ! $this->resource->isReplayExpired() && WebhookDiagnostics::mayView($request);

        return [
            'id' => $this->public_id,
            'event_type' => $this->event_type,
            'schema_version' => (int) $this->schema_version,
            'occurred_at' => $this->occurred_at?->toIso8601String(),
            'payload' => $this->when($showPayload, fn () => $this->payload),
            'replay_until' => $retiredReview ? null : $this->resource->replayUntil()->toIso8601String(),
            'payload_purged_at' => $this->payload_purged_at?->toIso8601String(),
            'status' => $this->status?->name,
            'destination_generation' => $this->destination_generation,
            'cancellation_reason' => $this->cancellation_reason,
            'http_status_code' => $this->http_status_code,
            'response_body' => $this->when($showPayload, function (): ?string {
                $last = $this->attempts->sortByDesc('attempt_number')->first();

                return $last ? (new TenantWebhookDeliveryAttemptResource($last))->responseSummary() : null;
            }),
            'last_error' => WebhookDiagnostics::safeError($this->last_error),
            'retry_eligible' => $this->whenLoaded('webhook', fn () => $this->resource->canReplayTo($this->webhook)),
            'attempt_count' => (int) $this->attempt_count,
            'manual_replay_count' => (int) $this->manual_replay_count,
            'next_retry_at' => $this->next_retry_at?->toIso8601String(),
            'is_overdue' => $this->next_retry_at?->lt(now()->subMinutes(5)) ?? false,
            'delivered_at' => $this->delivered_at?->toIso8601String(),
            'exhausted_at' => $this->exhausted_at?->toIso8601String(),
            'attempts' => $this->when(! $retiredReview, fn () => TenantWebhookDeliveryAttemptResource::collection($this->whenLoaded('attempts'))),
            'replay_request' => $this->whenLoaded('latestReplayRequest', fn () => [
                'id' => $this->latestReplayRequest->public_id,
                'status' => $this->latestReplayRequest->status->name,
                'error' => WebhookDiagnostics::safeError($this->latestReplayRequest->error),
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
