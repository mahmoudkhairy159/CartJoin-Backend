<?php

declare(strict_types=1);

namespace Modules\User\App\resources\User\UserAddress;

use Illuminate\Http\Resources\Json\JsonResource;

class UserAddressResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'tenant_id' => $this->tenant_id,
            'type' => $this->type?->value,
            'type_label' => $this->type?->label(),
            'label' => $this->label,
            'phone' => $this->phone,
            'address' => $this->address,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'city_id' => $this->city_id,
            'state_id' => $this->state_id,
            'country_id' => $this->country_id,
            'postal_code' => $this->postal_code,
            'is_default_shipping' => $this->isDefaultShipping($request),
            'is_default_billing' => $this->isDefaultBilling($request),
            'created_at' => $this->created_at?->toISO8601String(),
            'updated_at' => $this->updated_at?->toISO8601String(),
            'user' => $this->whenLoaded('user', function () {
                return [
                    'id' => $this->user->id,
                    'name' => $this->user->name,
                    'default_shipping_address_id' => $this->user->default_shipping_address_id,
                    'default_billing_address_id' => $this->user->default_billing_address_id,
                ];
            }),
        ];
    }

    /**
     * Whether this address is the authenticated customer's default shipping
     * address, resolved from the authenticated owner (never a request-body
     * value).
     */
    protected function isDefaultShipping($request): bool
    {
        return (int) $request->user('user-api')?->default_shipping_address_id === (int) $this->id;
    }

    protected function isDefaultBilling($request): bool
    {
        return (int) $request->user('user-api')?->default_billing_address_id === (int) $this->id;
    }
}
