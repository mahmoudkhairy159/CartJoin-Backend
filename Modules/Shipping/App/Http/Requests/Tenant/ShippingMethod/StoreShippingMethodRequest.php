<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Http\Requests\Tenant\ShippingMethod;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class StoreShippingMethodRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(['flat_rate', 'weight_based', 'free', 'pickup'])],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'estimated_days' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'carrier' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
