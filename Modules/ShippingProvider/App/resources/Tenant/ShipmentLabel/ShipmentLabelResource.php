<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\resources\Tenant\ShipmentLabel;

use Illuminate\Http\Resources\Json\JsonResource;

class ShipmentLabelResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'shipment_id' => $this->shipment_id,
            'provider_id' => $this->provider_id,
            'label_url' => $this->label_url,
            'tracking_number' => $this->tracking_number,
            'provider' => $this->whenLoaded('provider', fn () => [
                'id' => $this->provider->id,
                'code' => $this->provider->code,
                'name' => $this->provider->name,
            ]),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
