<?php

declare(strict_types=1);

namespace Modules\Inventory\App\resources\Tenant\InventoryBalance;

use Illuminate\Http\Resources\Json\JsonResource;

class InventoryBalanceResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'variant_id' => $this->variant_id,
            'variant_sku' => $this->whenLoaded('variant', fn () => $this->variant?->sku),
            'product_id' => $this->whenLoaded('variant', fn () => $this->variant?->product?->id),
            'product_name' => $this->whenLoaded('variant', fn () => $this->variant?->product?->name),
            'location_id' => $this->location_id,
            'location_name' => $this->whenLoaded('location', fn () => $this->location?->name ?: $this->location?->code),
            'on_hand' => $this->on_hand,
            'reserved' => $this->reserved,
            'available' => $this->available,
            'low_stock_threshold' => $this->low_stock_threshold,
            'is_low_stock' => $this->low_stock_threshold !== null && $this->available <= $this->low_stock_threshold,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
