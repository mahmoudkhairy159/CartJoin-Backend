<?php

declare(strict_types=1);

namespace Modules\Cart\App\Http\Requests\User\Cart;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

final class ApplyGiftCardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['code' => ['required', 'string', 'min:12', 'max:64'], 'requested_amount' => ['required', 'decimal:0,2', 'gt:0']];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json(['errors' => $validator->errors(), 'message' => __('validation.failed'), 'statusCode' => 422], 422));
    }
}
