<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Http\Resources\Vendor\OrderReturn;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Vendor-redacted return.
 *
 * Two structural omissions, not conditional redaction:
 *
 *   1. **No customer PII** — no `user_id`, no customer-authored `reason` or
 *      `notes`, no shipment tracking. A vendor inspects goods; they are not
 *      party to the customer relationship.
 *   2. **Own lines only.** `items` is eager-loaded vendor-scoped by
 *      ReturnService::findForVendor(), so this resource must never call
 *      `load('items')` upstream — that would swap in the full cross-vendor
 *      set and leak a competitor's quantities and inspection notes.
 */
class ReturnRequestResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'order_id' => $this->order_id,
            'return_number' => $this->return_number,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'approved_at' => $this->approved_at,
            'received_at' => $this->received_at,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(static fn ($item): array => [
                'id' => $item->id,
                'order_item_id' => $item->order_item_id,
                'variant_id' => $item->variant_id,
                'quantity_requested' => $item->quantity_requested,
                'quantity_received' => $item->quantity_received,
                'condition' => $item->condition?->value,
                'condition_label' => $item->condition?->label(),
                'restock' => $item->restock,
                'vendor_recommendation' => $item->vendor_recommendation?->value,
                'vendor_recommendation_label' => $item->vendor_recommendation?->label(),
                'inspection_notes' => $item->inspection_notes,
                'inspected_at' => $item->inspected_at,
                'restocked_at' => $item->restocked_at,
            ])),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
