<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Http\Requests\User\OrderReturn;

use Illuminate\Contracts\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

/**
 * Reverse-logistics tracking supplied by the customer (REQ-053-012).
 *
 * `received_at` is deliberately absent: only the tenant's inspection step
 * may declare that goods arrived, so a customer cannot close their own
 * return by asserting delivery.
 */
class StoreReturnShipmentRequest extends BaseFormRequest
{
    public function validationData(): array
    {
        return [...parent::validationData(), 'idempotency_key' => $this->header('Idempotency-Key')];
    }

    public function rules(): array
    {
        return [
            'carrier' => ['required', 'string', 'max:255'],
            'tracking_number' => ['required', 'string', 'max:255'],
            'tracking_url' => ['nullable', 'url:http,https', 'max:255'],
            'shipped_at' => ['nullable', 'date', 'before_or_equal:now'],
            'idempotency_key' => ['nullable', 'uuid'],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        parent::failedValidation($validator);
    }
}
