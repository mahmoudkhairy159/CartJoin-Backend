<?php

declare(strict_types=1);

namespace Modules\Inventory\App\resources\Vendor\InventoryVariant;

use Illuminate\Http\Resources\Json\JsonResource;

class InventoryVariantResource extends JsonResource
{
    public function toArray($request): array
    {
        $label = $this->name;

        if (! $label && $this->resource->relationLoaded('attributeValues')) {
            $label = $this->attributeValues->sortBy('id')->pluck('label')->filter()->implode(' / ');
        }

        return [
            'variant_id' => $this->id,
            'product_id' => $this->product_id,
            'product_name' => $this->whenLoaded('product', fn () => $this->product?->name),
            'variant_name' => $label ?: $this->sku,
            'sku' => $this->sku,
        ];
    }
}
