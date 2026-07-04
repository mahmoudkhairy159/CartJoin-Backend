<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Http\Requests\Tenant\ShippingRate;

class UpdateShippingRateRequest extends StoreShippingRateRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        $rules['rate'] = ['sometimes', 'numeric', 'min:0'];

        return $rules;
    }
}
