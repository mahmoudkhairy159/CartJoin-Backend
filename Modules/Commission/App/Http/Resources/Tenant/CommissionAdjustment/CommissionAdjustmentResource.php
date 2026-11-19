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
            // Selected column from the tenant CommissionAdjustmentController's
            // tenant-scoped subquery, not a relation — so no whenLoaded().
            // Null when this tenant has no `tenant_vendors` row for the vendor
            // (and on the store response, which does not re-read); the
            // dashboard degrades to plain text.
            'tenant_vendor_id' => $this->tenant_vendor_id,
            'order_id' => $this->order_id,
            'order_number' => $this->whenLoaded('order', fn () => $this->order?->order_number),
            'order_item_id' => $this->order_item_id,
            'refund_id' => $this->refund_id,
            'order_item_commission_id' => $this->order_item_commission_id,
            'source_settlement_id' => $this->source_settlement_id,
            'currency_id' => $this->currency_id,
            // Display-only — emitted only when the serving controller
            // eager-loaded `currency` (the admin surface does).
            'currency_code' => $this->whenLoaded('currency', fn () => $this->currency?->code),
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
