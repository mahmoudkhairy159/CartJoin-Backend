<?php

declare(strict_types=1);

namespace Modules\Inventory\App\resources\Shared;

use Illuminate\Http\Resources\Json\JsonResource;

class InventoryAdjustmentItemResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'variant_id' => $this->variant_id,
            'variant_sku' => $this->whenLoaded('variant', fn () => $this->variant?->sku),
            'product_id' => $this->whenLoaded('variant', fn () => $this->variant?->product?->id),
            'product_name' => $this->whenLoaded('variant', fn () => $this->variant?->product?->name),
            'quantity_before' => $this->quantity_before,
            'quantity_change' => $this->quantity_change,
            'quantity_after' => $this->quantity_after,
        ];
    }
}
