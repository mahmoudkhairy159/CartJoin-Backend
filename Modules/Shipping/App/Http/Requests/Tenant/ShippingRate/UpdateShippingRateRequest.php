<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Http\Requests\Tenant\ShippingRate;

class UpdateShippingRateRequest extends StoreShippingRateRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        $rules['rate'][0] = 'sometimes';

        return $rules;
    }
}
