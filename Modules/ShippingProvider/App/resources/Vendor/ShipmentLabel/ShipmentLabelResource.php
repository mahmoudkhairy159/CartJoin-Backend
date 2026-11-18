<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\resources\Vendor\ShipmentLabel;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Vendor-portal label resource. Mirrors the Tenant ShipmentLabelResource shape
 * exactly (api-contracts.md): label_url + tracking_number + provider summary.
 * The Vendor surface never exposes tenant-wide aggregates — only the vendor's
 * own sub-order labels.
 */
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
            'is_test' => str_starts_with((string) $this->resource->getRawOriginal('label_path'), 'shipping-test-labels/'),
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
