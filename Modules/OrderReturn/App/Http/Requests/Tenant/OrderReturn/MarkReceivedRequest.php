<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Http\Requests\Tenant\OrderReturn;

use Illuminate\Validation\Rule;
use Illuminate\Contracts\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\OrderReturn\App\Enums\ReturnItemCondition;

/**
 * Record a receipt batch. An explicit zero can account for a missing line when finalizing.
 */
class MarkReceivedRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'items' => ['present', 'array'],
            'items.*.return_item_id' => ['required', 'integer', 'min:1', 'distinct'],
            'items.*.quantity_received' => ['required', 'integer', 'min:0'],
            'items.*.condition' => ['required', 'integer', Rule::in(ReturnItemCondition::getValues())],
            'items.*.restock' => ['nullable', 'boolean'],
            'shipment_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'request_id' => ['sometimes', 'uuid'],
            'finalize' => ['sometimes', 'boolean'],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        parent::failedValidation($validator);
    }
}
