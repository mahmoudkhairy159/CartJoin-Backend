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
            'product_id' => $this->whenLoaded('orderItem', fn () => $this->orderItem?->product_id),
            'product_name' => $this->whenLoaded('orderItem', fn () => $this->orderItem?->product_name),
            'sku' => $this->whenLoaded('orderItem', fn () => $this->orderItem?->sku),
            // The purchase snapshot `order_items` already stores. Without it a
            // return line is an unreadable pair of foreign keys. Money is
            // copied verbatim (DECIMAL → string); nothing is computed here.
            'product_id' => $this->whenLoaded('orderItem', fn () => $this->orderItem?->product_id),
            'product_name' => $this->whenLoaded('orderItem', fn () => $this->orderItem?->product_name),
            'variant_name' => $this->whenLoaded('orderItem', fn () => $this->orderItem?->variant_name),
            'sku' => $this->whenLoaded('orderItem', fn () => $this->orderItem?->sku),
            'vendor_id' => $this->whenLoaded('orderItem', fn () => $this->orderItem?->vendor_id),
            'image_url' => $this->whenLoaded('orderItem', fn () => $this->orderItem?->image_url),
            'unit_price' => $this->whenLoaded(
                'orderItem',
                fn () => $this->orderItem === null ? null : (string) $this->orderItem->unit_price,
            ),
            // The ORIGINAL order line amount — not a requested or approved
            // refund amount, neither of which this module records.
            'line_total' => $this->whenLoaded(
                'orderItem',
                fn () => $this->orderItem === null ? null : (string) $this->orderItem->line_total,
            ),
            'variant_id' => $this->variant_id,
            'quantity_requested' => $this->quantity_requested,
            'quantity_received' => $this->quantity_received,
            'quantity_to_restock' => $this->restockQuantity(),
            'restock_location_id' => $this->restock_location_id,
            'stock_disposition' => $this->stockDisposition(),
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
