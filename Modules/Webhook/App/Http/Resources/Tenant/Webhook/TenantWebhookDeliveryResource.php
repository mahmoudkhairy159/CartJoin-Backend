<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Http\Resources\Tenant\Webhook;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

class TenantWebhookDeliveryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $retiredReview = $this->resource->isRetiredReviewPublication();

        return [
            'id' => $this->public_id,
            'event_type' => $this->event_type,
            'schema_version' => (int) $this->schema_version,
            'occurred_at' => $this->occurred_at?->toIso8601String(),
            'payload' => $retiredReview ? Arr::only($this->payload ?? [], ['review_id', 'product_id', 'rating', 'is_verified_purchase']) : $this->payload,
            'status' => $this->status?->name,
            'http_status_code' => $this->http_status_code,
            'response_body' => $retiredReview ? null : $this->response_body,
            'last_error' => $this->last_error,
            'attempt_count' => (int) $this->attempt_count,
            'manual_replay_count' => (int) $this->manual_replay_count,
            'next_retry_at' => $this->next_retry_at?->toIso8601String(),
            'delivered_at' => $this->delivered_at?->toIso8601String(),
            'exhausted_at' => $this->exhausted_at?->toIso8601String(),
            'attempts' => $this->when(! $retiredReview, fn () => TenantWebhookDeliveryAttemptResource::collection($this->whenLoaded('attempts'))),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
