<?php

declare(strict_types=1);

namespace Modules\Refund\App\Http\Resources\Tenant\Refund;

use Illuminate\Http\Resources\Json\JsonResource;

class RefundResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'order_id' => $this->order_id,
            'payment_id' => $this->payment_id,
            'amount' => (string) $this->amount,
            'currency_id' => $this->currency_id,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'reason' => $this->reason,
            'provider_refund_id' => $this->provider_refund_id,
            'settled_at' => $this->settled_at,
            'failure_reason' => $this->failure_reason,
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
