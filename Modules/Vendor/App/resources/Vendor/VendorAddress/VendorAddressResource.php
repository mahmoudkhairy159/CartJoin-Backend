<?php

declare(strict_types=1);

namespace Modules\Vendor\App\resources\Vendor\VendorAddress;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Self-service resource for the vendor portal (vendor-api guard). Omits
 * tenant_id (vendor-managed addresses are not tenant-scoped from the portal).
 */
class VendorAddressResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'vendor_id' => $this->vendor_id,
            'type' => $this->type,
            'type_key' => $this->type?->name ? strtolower($this->type->name) : null,
            'type_label' => $this->type?->label(),
            'country_id' => $this->country_id,
            'state_id' => $this->state_id,
            'city_id' => $this->city_id,
            'line1' => $this->line1,
            'line2' => $this->line2,
            'postal_code' => $this->postal_code,
            'phone' => $this->phone,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
