<?php

declare(strict_types=1);

namespace Modules\Inventory\App\resources\Tenant\InventoryMovement;

use Illuminate\Http\Resources\Json\JsonResource;

class InventoryMovementResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'variant_id' => $this->variant_id,
            'variant_sku' => $this->whenLoaded('variant', fn () => $this->variant?->sku),
            'product_id' => $this->whenLoaded('variant', fn () => $this->variant?->product?->id),
            'product_name' => $this->whenLoaded('variant', fn () => $this->variant?->product?->name),
            'location_id' => $this->location_id,
            'location_name' => $this->whenLoaded('location', fn () => $this->location?->name ?: $this->location?->code),
            'type' => [
                'value' => $this->type->value,
                'label' => $this->type->label(),
            ],
            'quantity' => $this->quantity,
            'reason' => $this->reason,
            'reference_type' => $this->reference_type,
            'reference_id' => $this->reference_id,
            'created_at' => $this->created_at,
        ];
    }
}
