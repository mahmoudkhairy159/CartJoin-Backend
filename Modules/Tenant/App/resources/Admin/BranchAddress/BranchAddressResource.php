<?php

declare(strict_types=1);

namespace Modules\Tenant\App\resources\Admin\BranchAddress;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Shared by the admin, tenant and storefront branch resources.
 *
 * `address` is translatable. It is emitted twice, matching the convention
 * every other translatable resource in the platform follows:
 *
 * - `address` — resolved for the request's locale, for display.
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
            'type' => $this->type?->value,
            'type_label' => $this->type?->label(),
            'phone' => $this->phone,
            'address' => $this->address,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'city_id' => $this->city_id,
            'state_id' => $this->state_id,
            'country_id' => $this->country_id,
            'postal_code' => $this->postal_code,

            'city' => $this->whenLoaded('city', function () {
                return $this->city ? [
                    'id' => $this->city->id,
                    'name' => $this->city->name,
                ] : null;
            }),
            'state' => $this->whenLoaded('state', function () {
                return $this->state ? [
                    'id' => $this->state->id,
                    'name' => $this->state->name,
                ] : null;
            }),
            'country' => $this->whenLoaded('country', function () {
                return $this->country ? [
                    'id' => $this->country->id,
                    'code' => $this->country->code,
                    'name' => $this->country->name,
                ] : null;
            }),

            // Translations
            'translations' => $this->getTranslationsArray(),

            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
