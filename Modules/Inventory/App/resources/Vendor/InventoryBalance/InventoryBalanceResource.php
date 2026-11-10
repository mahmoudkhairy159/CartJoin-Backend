<?php

declare(strict_types=1);

namespace Modules\Inventory\App\resources\Vendor\InventoryBalance;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\MissingValue;

class InventoryBalanceResource extends JsonResource
{
    public function toArray($request): array
    {
        $variant = $this->whenLoaded('variant');
        $variant = $variant instanceof MissingValue ? null : $variant;
        $product = $variant?->relationLoaded('product') ? $variant->product : null;
        $location = $this->whenLoaded('location');
        $location = $location instanceof MissingValue ? null : $location;

        return [
            'id' => $this->id,
            'variant_id' => $this->variant_id,
            // Product identity for the grid — without these a stock row can
            // only ever read "#12 / #3" (the raw variant/location ids).
            'product_id' => $variant?->product_id,
            'product_name' => $product?->name,
            'variant_name' => $variant?->name,
            'sku' => $variant?->sku,
            'location_id' => $this->location_id,
            // Readable location label — same shape the admin surface ships.
            // The vendor FE has no location lookup endpoint to resolve the
            // bare id against (no location index on this guard).
            'location_name' => $location?->name,
            'location_code' => $location?->code,
            'on_hand' => $this->on_hand,
            'reserved' => $this->reserved,
            'available' => $this->available,
            'low_stock_threshold' => $this->low_stock_threshold,
            'is_low_stock' => $this->low_stock_threshold !== null && $this->available <= $this->low_stock_threshold,
        ];
    }
}
