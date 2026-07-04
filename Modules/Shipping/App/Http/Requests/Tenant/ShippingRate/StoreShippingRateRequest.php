<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Http\Requests\Tenant\ShippingRate;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class StoreShippingRateRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'min_order_amount' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'max_order_amount' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'min_weight' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'max_weight' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'rate' => ['required', 'numeric', 'min:0'],
            'is_free' => ['sometimes', 'boolean'],
        ];
    }
}
