<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Http\Requests\Tenant\ShippingRate;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class StoreShippingRateRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'min_order_amount' => ['sometimes', 'nullable', 'decimal:0,2', 'numeric', 'between:0,99999999.99'],
            'max_order_amount' => ['sometimes', 'nullable', 'decimal:0,2', 'numeric', 'between:0,99999999.99'],
            'min_weight' => ['sometimes', 'nullable', 'decimal:0,3', 'numeric', 'between:0,9999999.999'],
            'max_weight' => ['sometimes', 'nullable', 'decimal:0,3', 'numeric', 'between:0,9999999.999'],
            'rate' => ['required', 'decimal:0,2', 'numeric', 'between:0,99999999.99'],
            'is_free' => ['sometimes', 'boolean'],
            'priority' => ['sometimes', 'integer', 'between:0,65535'],
        ];
    }
}
