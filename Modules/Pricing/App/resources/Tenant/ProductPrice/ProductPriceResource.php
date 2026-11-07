<?php

declare(strict_types=1);

namespace Modules\Pricing\App\resources\Tenant\ProductPrice;

use Illuminate\Http\Resources\Json\JsonResource;

class ProductPriceResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'variant_id' => $this->variant_id,
            'tenant_id' => $this->tenant_id,
            'vendor_id' => $this->vendor_id,
            'type' => $this->type?->value,
            'type_label' => $this->type?->label(),
            'price' => (string) $this->price,
            'min_quantity' => $this->min_quantity,
            'start_at' => $this->start_at?->toIso8601String(),
            'end_at' => $this->end_at?->toIso8601String(),
            'is_active' => $this->is_active,
            'variant' => $this->whenLoaded('variant', fn () => [
                'id' => $this->variant?->id,
                'sku' => $this->variant?->sku,
                'product_id' => $this->variant?->product_id,
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
