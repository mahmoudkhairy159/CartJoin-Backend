<?php

declare(strict_types=1);

namespace Modules\Cart\App\Http\Requests\User\Cart;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class ShippingEstimateRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'address' => ['required', 'array'],
            'address.country' => ['required', 'string', 'max:4'],
            'address.region' => ['required', 'string', 'max:120'],
            'address.city' => ['nullable', 'string', 'max:120'],
            'address.postal_code' => ['nullable', 'string', 'max:32'],
        ];
    }
}
