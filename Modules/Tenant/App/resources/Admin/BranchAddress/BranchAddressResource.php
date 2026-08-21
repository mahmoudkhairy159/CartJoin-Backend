<?php

namespace Modules\Tenant\App\resources\Admin\BranchAddress;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Shared by the admin, tenant and storefront branch resources.
 *
 * `address` and `label` are translatable. They are emitted twice, matching the
 * convention every other translatable resource in the platform follows:
 *
 * - `address` / `label` — resolved for the request's locale, for display.
 * - `translations[]` — one row per locale, for edit forms.
 */
class BranchAddressResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'branch_id' => $this->branch_id,
            'type' => $this->type,
            'label' => $this->label,
            'phone' => $this->phone,
            'address' => $this->address,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'city_id' => $this->city_id,
            'state_id' => $this->state_id,
            'country_id' => $this->country_id,
            'postal_code' => $this->postal_code,

            // Translations
            'translations' => $this->getTranslationsArray(),

            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
