<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Http\Requests\Tenant\Adjustment;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Modules\Wallet\App\Support\Money;

final class StoreWalletAdjustmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'direction' => ['required', 'integer', 'in:1,2'],
            'amount' => ['required', 'string'],
            'reason_code' => ['required', 'string', 'max:64'],
            'note' => ['required', 'string', 'max:2000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! Money::isValidPositiveAmount($this->input('amount'))) {
                $validator->errors()->add('amount', __('wallet::app.wallet-invalid-amount'));
            }
            if (! $this->hasHeader('Idempotency-Key')) {
                $validator->errors()->add('idempotency_key', __('wallet::app.wallet-idempotency-conflict'));
            }
        });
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
