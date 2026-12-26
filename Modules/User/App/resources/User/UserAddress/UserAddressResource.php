<?php

declare(strict_types=1);

namespace Modules\User\App\resources\User\UserAddress;

class UserAddressResource extends BaseUserAddressResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        // Every item is scoped to this request's authenticated store customer.
        // Read both default pointers once, including when no membership exists.
        $key = self::class.'.membership';
        if (! $request->attributes->has($key)) {
            $request->attributes->set($key, $request->user('user-api')?->currentStoreRelationship());
        }
        $membership = $request->attributes->get($key);

        return [
            ...parent::toArray($request),
            'is_default_shipping' => $membership?->default_shipping_address_id === $this->id,
            'is_default_billing' => $membership?->default_billing_address_id === $this->id,
            'user' => $this->whenLoaded('user', function () use ($membership) {
                return [
                    'id' => $this->user->id,
                    'name' => $this->user->name,
                    'default_shipping_address_id' => $membership?->default_shipping_address_id,
                    'default_billing_address_id' => $membership?->default_billing_address_id,
                ];
            }),
        ];
    }
}
