<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Http\Resources\Vendor\OrderReturn;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\OrderReturn\App\Http\Resources\ReplacementOrderResource;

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
            // Readable order label, matching the Vendor ShipmentResource embed
            // shape ({id, order_number}) so every vendor surface agrees. The
            // order NUMBER only — nothing from the order that would reintroduce
            // the customer PII this resource structurally omits.
            'order' => $this->whenLoaded('order', fn () => $this->order ? [
                'id' => $this->order->id,
                'order_number' => $this->order->order_number,
            ] : null),
            'return_number' => $this->return_number,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'replacement_order' => ReplacementOrderResource::forReturn($this->resource),
            'approved_at' => $this->approved_at,
            'received_at' => $this->received_at,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(static fn ($item): array => [
                'id' => $item->id,
                'order_item_id' => $item->order_item_id,
                // The purchase snapshot `order_items` already stores, matching
                // the Tenant ReturnItemResource's shape. Without it a return
                // line is an unreadable pair of foreign keys. These are
                // immutable snapshot COLUMNS on `order_items` — they survive
                // product deletion, so a historical return stays readable.
                // Vendor-safe by construction: `items` is already eager-loaded
                // vendor-scoped, so every line here is this vendor's own.
                'product_id' => $item->relationLoaded('orderItem') ? $item->orderItem?->product_id : null,
                'product_name' => $item->relationLoaded('orderItem') ? $item->orderItem?->product_name : null,
                'variant_name' => $item->relationLoaded('orderItem') ? $item->orderItem?->variant_name : null,
                'sku' => $item->relationLoaded('orderItem') ? $item->orderItem?->sku : null,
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
