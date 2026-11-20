<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Http\Requests\Admin\Account;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

final class WalletAccountStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'tenant_id' => ['sometimes', 'integer', 'min:1'],
            'reason_code' => ['required', 'string', 'max:64'],
            'note' => ['nullable', 'string', 'max:2000'],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'errors' => $validator->errors(),
            'message' => __('wallet::app.validation-error-message'),
            'statusCode' => 422,
        ], 422));
    }
}
