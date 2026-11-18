<?php

declare(strict_types=1);

namespace Modules\Payment\App\Http\Requests\Api\Payment;

use Illuminate\Contracts\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class SimulatePaymentRequest extends BaseFormRequest
{
    protected function failedValidation(Validator $validator): void
    {
        parent::failedValidation($validator);
    }

    public function rules(): array
    {
        return ['event_id' => ['required', 'uuid'], 'outcome' => ['required', 'in:succeeded,failed']];
    }
}
