<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Http\Requests\User\Checkout;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Modules\Wallet\App\Support\Money;

/**
 * Wallet preview request (T070). Side-effect-free validation.
 */
final class WalletPreviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'currency_id' => ['required', 'integer', 'min:1'],
            'shipping_address' => ['required_with:shipping_method_id', 'array'],
            'shipping_address.country' => ['required_with:shipping_address', 'string', 'size:2'],
            'shipping_address.city' => ['nullable', 'string', 'max:100'],
            'shipping_address.state' => ['nullable', 'string', 'max:100'],
            'shipping_address.postal_code' => ['nullable', 'string', 'max:20'],
            'shipping_method_id' => ['required_with:shipping_address', 'integer', 'min:1'],
            'quote_revision' => ['sometimes', 'string', 'size:64'],
            'requested_amount' => ['nullable', 'string'],
            'use_maximum' => ['nullable', 'integer', 'in:0,1'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $useMax = (int) ($this->input('use_maximum', 0)) === 1;
            $amount = $this->input('requested_amount');

            if ((! $useMax && $amount === null) || ($amount !== null && ! Money::isValidPositiveAmount($amount))) {
                $validator->errors()->add('requested_amount', __('wallet::app.wallet-invalid-amount'));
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
