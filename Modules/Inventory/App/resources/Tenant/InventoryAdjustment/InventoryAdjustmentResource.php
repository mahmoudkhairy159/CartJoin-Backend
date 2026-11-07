<?php

declare(strict_types=1);

namespace Modules\Inventory\App\resources\Tenant\InventoryAdjustment;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Inventory\App\resources\Shared\InventoryAdjustmentItemResource;

class InventoryAdjustmentResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'location_id' => $this->location_id,
            'location_name' => $this->whenLoaded('location', fn () => $this->location?->name ?: $this->location?->code),
            'reason' => $this->reason,
            'notes' => $this->notes,
            'status' => [
                'value' => $this->status->value,
                'label' => $this->status->label(),
            ],
            'items' => InventoryAdjustmentItemResource::collection($this->whenLoaded('items')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
