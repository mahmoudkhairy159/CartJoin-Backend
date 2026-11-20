<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Http\Requests\Tenant\OrderReturn;

use Illuminate\Contracts\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class RestockReturnRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'locations' => ['sometimes', 'array'],
            'locations.*.return_item_id' => ['required', 'integer', 'min:1', 'distinct'],
            'locations.*.location_id' => ['required', 'integer', 'min:1'],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        parent::failedValidation($validator);
    }
}
