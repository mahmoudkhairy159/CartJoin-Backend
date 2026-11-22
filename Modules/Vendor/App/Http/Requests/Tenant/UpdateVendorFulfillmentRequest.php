<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Requests\Tenant;

use Illuminate\Contracts\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class UpdateVendorFulfillmentRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'branches' => ['present', 'array', 'max:100'],
            'branches.*' => ['array:branch_id,can_stock,can_fulfill'],
            'branches.*.branch_id' => ['required', 'integer', 'min:1', 'distinct'],
            'branches.*.can_stock' => ['required', 'boolean'],
            'branches.*.can_fulfill' => ['required', 'boolean'],
            'timezone' => ['required', 'timezone'],
            'hours' => ['present', 'nullable', 'array', 'max:42'],
            'hours.*' => ['array:day,opens,closes'],
            'hours.*.day' => ['required', 'integer', 'between:1,7'],
            'hours.*.opens' => ['required', 'date_format:H:i'],
            'hours.*.closes' => ['required', 'date_format:H:i'],
            'delivery_areas' => ['present', 'array', 'max:100'],
            'delivery_areas.*' => ['array:country,city'],
            'delivery_areas.*.country' => ['required', 'regex:/^[A-Za-z]{2}$/'],
            'delivery_areas.*.city' => ['nullable', 'string', 'max:100'],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        parent::failedValidation($validator);
    }
}
