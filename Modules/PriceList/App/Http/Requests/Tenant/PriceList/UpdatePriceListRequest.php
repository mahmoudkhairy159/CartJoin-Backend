<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Http\Requests\Tenant\PriceList;

use Illuminate\Validation\Rule;
use Modules\PriceList\App\Enums\PriceListAudience;

class UpdatePriceListRequest extends PriceListRevisionRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'currency_id' => [
                'sometimes',
                'required',
                'integer',
                Rule::exists('currencies', 'id')->where('is_active', 1),
            ],
            'audience_type' => ['sometimes', 'required', 'integer', Rule::enum(PriceListAudience::class)],
            'user_group_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'priority' => ['sometimes', 'integer', 'between:-2147483648,2147483647'],
            'is_active' => ['sometimes', 'boolean'],
            'valid_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'valid_to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ];
    }
}
