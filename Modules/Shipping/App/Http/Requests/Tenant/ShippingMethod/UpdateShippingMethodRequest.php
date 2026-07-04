<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Http\Requests\Tenant\ShippingMethod;

use Illuminate\Validation\Rule;

class UpdateShippingMethodRequest extends StoreShippingMethodRequest
{
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'type' => ['sometimes', Rule::in(['flat_rate', 'weight_based', 'free', 'pickup'])],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'estimated_days' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'carrier' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
