<?php

declare(strict_types=1);

namespace Modules\Webhook\App\Http\Resources\Tenant\Webhook;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Webhook\App\Models\TenantWebhookDelivery;

/** @mixin TenantWebhookDelivery */
final class WebhookReconciliationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $references = [];
        if (! $this->isRetiredReviewPublication()) {
            $keys = ['order_id', 'invoice_id', 'payment_id', 'refund_id', 'shipment_id',
                'product_id', 'review_id', 'return_id', 'variant_id', 'user_id'];
            foreach ($keys as $key) {
                $id = $this->payload[$key] ?? null;
                if (is_int($id) && $id > 0) {
                    $references[$key] = $id;
                }
            }
            $orderIds = $this->payload['order_ids'] ?? [];
            if (is_array($orderIds)) {
                $references['order_ids'] = array_values(array_filter($orderIds, fn ($id) => is_int($id) && $id > 0));
            }
        }

        return [
            'id' => $this->public_id,
            'event_id' => $this->event_key,
            'webhook_id' => (int) $this->tenant_webhook_id,
            'endpoint' => $this->webhook?->name ?? $this->webhook?->url_origin,
            'endpoint_available' => $this->webhook !== null && $this->webhook->removed_at === null,
            'event_type' => $this->event_type,
            'status' => $this->status->name,
            'occurred_at' => $this->occurred_at->toIso8601String(),
            'replay_until' => $this->isRetiredReviewPublication() ? null : $this->replayUntil()->toIso8601String(),
            'retry_eligible' => $this->canReplayTo($this->webhook),
            'references' => (object) $references,
        ];
    }
}
