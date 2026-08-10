<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Http\Requests\Tenant\Adjustment;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Loyalty\App\Http\Requests\Tenant\Concerns\FormatsValidationErrors;

final class StoreAdjustmentRequest extends FormRequest
{
    use FormatsValidationErrors;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'points' => ['required', 'integer', 'not_in:0'],
            'reason_code' => ['required', 'integer', 'min:1'],
            'explanation' => ['required', 'string', 'max:2000'],
            'credit_expiry_policy' => ['sometimes', 'integer', 'min:1'],
            'credit_expires_at' => ['nullable', 'date', 'after:now'],
            'idempotency_key' => ['required', 'string', 'max:128'],
        ];
    }
}
