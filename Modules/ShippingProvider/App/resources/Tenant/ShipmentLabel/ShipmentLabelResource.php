<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\resources\Tenant\ShipmentLabel;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\ShippingProvider\App\Carriers\DhlTrackingPolicy;

class ShipmentLabelResource extends JsonResource
{
    public function toArray($request): array
    {
        $provider = $this->relationLoaded('provider') ? $this->provider : null;

        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'shipment_id' => $this->shipment_id,
            'provider_id' => $this->provider_id,
            'label_url' => $this->label_url,
            'is_test' => str_starts_with((string) $this->resource->getRawOriginal('label_path'), 'shipping-test-labels/'),
            'tracking_number' => $this->tracking_number,
            'dhl_lookup_available' => $provider?->code === 'dhl' && $provider->status === 1
                && (int) $provider->supports_tracking === 1 && DhlTrackingPolicy::allows((int) $this->tenant_id)
                && DhlTrackingPolicy::trackingNumber($this->resource) !== null,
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
