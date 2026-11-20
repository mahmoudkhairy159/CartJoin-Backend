<?php

declare(strict_types=1);

namespace Modules\Shipping\App\resources\Tenant\ShipmentEvent;

use Illuminate\Http\Resources\Json\JsonResource;

class ShipmentEventResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'shipment_id' => $this->shipment_id,
            'tenant_id' => $this->tenant_id,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'is_verified' => (bool) $this->is_verified,
            'is_test' => (bool) $this->is_test,
            'description' => $this->description,
            'location' => $this->location,
            'occurred_at' => $this->occurred_at,
            'created_at' => $this->created_at,
        ];
    }
}
