<?php

declare(strict_types=1);

namespace Modules\Vendor\App\resources\User\VendorAddress;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public storefront resource (user-api guard). Exposes only the location
 * fields a customer needs for returns and office addresses, with no internal
 * `tenant_id` and no private phone contact.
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
        ];
    }
}
