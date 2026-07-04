<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Http\Requests\Tenant\ShippingMethod;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Shipping\App\Enums\ShippingMethodType;

class StoreShippingMethodRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            // Translatable name (astrotomic) — accept both scalar + locale map.
            'name' => ['required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'type' => ['required', 'integer', Rule::in(ShippingMethodType::values())],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'estimated_days' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'carrier' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
