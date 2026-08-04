<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Http\Resources\Tenant\OrderReturn;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The full internal view of a return line, including the vendor's advisory
 * verdict — which exists precisely so the tenant admin can read it.
 */
class ReturnItemResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'order_item_id' => $this->order_item_id,
            'variant_id' => $this->variant_id,
            'quantity_requested' => $this->quantity_requested,
            'quantity_received' => $this->quantity_received,
            'condition' => $this->condition?->value,
            'condition_label' => $this->condition?->label(),
            'restock' => $this->restock,
            'vendor_recommendation' => $this->vendor_recommendation?->value,
            'vendor_recommendation_label' => $this->vendor_recommendation?->label(),
            'inspection_notes' => $this->inspection_notes,
            'inspected_at' => $this->inspected_at,
            'restocked_at' => $this->restocked_at,
        ];
    }
}
