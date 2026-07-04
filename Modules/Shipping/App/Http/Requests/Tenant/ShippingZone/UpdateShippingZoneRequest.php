<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Http\Requests\Tenant\ShippingZone;

class UpdateShippingZoneRequest extends StoreShippingZoneRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        // Everything is optional on update.
        $rules['name'] = ['sometimes', 'string', 'max:255'];

        return $rules;
    }
}
