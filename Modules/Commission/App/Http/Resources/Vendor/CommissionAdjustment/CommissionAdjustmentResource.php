<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Resources\Vendor\CommissionAdjustment;

use Illuminate\Http\Resources\Json\JsonResource;

class CommissionAdjustmentResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'vendor_id' => $this->vendor_id,
            // The references the adjustment was written against. All four are
            // real nullable columns on `commission_adjustments` and are already
            // serialized by the Tenant sibling; without them a vendor sees a
            // signed amount with nothing to trace it back to. Nullable by
            // design — a manual/goodwill adjustment carries none of them, and a
            // refund-driven reversal carries `refund_id` + `order_item_id`.
            'order_id' => $this->order_id,
            'order_item_id' => $this->order_item_id,
            'refund_id' => $this->refund_id,
            'order_item_commission_id' => $this->order_item_commission_id,
            'currency_id' => $this->currency_id,
            'currency' => $this->whenLoaded('currency', fn () => $this->currency ? [
                'id' => $this->currency->id,
                'name' => $this->currency->name,
                'code' => $this->currency->code,
                'symbol' => $this->currency->symbol,
            ] : null),
            'amount' => (string) $this->amount,
            'type' => $this->type?->value,
            'type_label' => $this->type?->label(),
            'reason' => $this->reason,
            'created_at' => $this->created_at,
        ];
    }
}
