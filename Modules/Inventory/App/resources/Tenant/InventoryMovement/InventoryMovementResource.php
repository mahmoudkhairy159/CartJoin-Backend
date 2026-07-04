<?php

declare(strict_types=1);

namespace Modules\Inventory\App\resources\Tenant\InventoryMovement;

use Illuminate\Http\Resources\Json\JsonResource;

class InventoryMovementResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'             => $this->id,
            'tenant_id'      => $this->tenant_id,
            'variant_id'     => $this->variant_id,
            'location_id'    => $this->location_id,
            'type'           => [
                'value' => $this->type->value,
                'label' => $this->type->label(),
            ],
            'quantity'       => $this->quantity,
            'reason'         => $this->reason,
            'reference_type' => $this->reference_type,
            'reference_id'   => $this->reference_id,
            'created_at'     => $this->created_at,
        ];
    }
}
