<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Resources\Tenant\CommissionAdjustment;

use Illuminate\Http\Resources\Json\JsonResource;

class CommissionAdjustmentResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'vendor_id' => $this->vendor_id,
            'vendor_name' => $this->whenLoaded('vendor', fn () => $this->vendor?->name),
            'order_id' => $this->order_id,
            'order_item_id' => $this->order_item_id,
            'refund_id' => $this->refund_id,
            'order_item_commission_id' => $this->order_item_commission_id,
            'currency_id' => $this->currency_id,
            'amount' => (string) $this->amount,
            'type' => $this->type?->value,
            'type_label' => $this->type?->label(),
            'reason' => $this->reason,
            'actor_id' => $this->actor_id,
            'actor_type' => $this->actor_type,
            'metadata' => $this->metadata,
            'created_at' => $this->created_at,
        ];
    }
}
