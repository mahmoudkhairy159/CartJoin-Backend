<?php

declare(strict_types=1);

namespace Modules\Refund\App\Http\Resources\User\Refund;

use Illuminate\Http\Resources\Json\JsonResource;

class RefundResource extends JsonResource
{
    /**
     * Customer-facing resource. `provider_refund_id` and `failure_reason` are
     * structurally omitted for the same reason the vendor surface omits them:
     * they are raw gateway/dispute internals, and the buyer is the lowest-trust
     * actor of the four surfaces. `reason` (the tenant-authored refund reason)
     * is kept — that one is written for the customer.
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'order_id' => $this->order_id,
            'payment_id' => $this->payment_id,
            'amount' => (string) $this->amount,
            'shipping_amount' => (string) ($this->shipping_amount ?? '0.00'),
            'currency_id' => $this->currency_id,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'reason' => $this->reason,
            'settled_at' => $this->settled_at,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(static fn ($item): array => [
                'order_item_id' => $item->order_item_id,
                'quantity' => $item->quantity,
                'amount' => (string) $item->amount,
                'tax_amount' => (string) $item->tax_amount,
            ])),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
