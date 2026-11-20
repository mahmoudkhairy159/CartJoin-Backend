<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Http\Requests\Tenant\OrderReturn;

use Illuminate\Contracts\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class CloseMissingReturnShipmentRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:10', 'max:255']];
    }

    protected function failedValidation(Validator $validator): void
    {
        parent::failedValidation($validator);
    }
}
