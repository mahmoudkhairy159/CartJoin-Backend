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
            'order_item_id' => $this->order_item_id,
            'currency_id' => $this->currency_id,
            'amount' => (string) $this->amount,
            'type' => $this->type?->value,
            'type_label' => $this->type?->label(),
            'reason' => $this->reason,
            'created_at' => $this->created_at,
        ];
    }
}
