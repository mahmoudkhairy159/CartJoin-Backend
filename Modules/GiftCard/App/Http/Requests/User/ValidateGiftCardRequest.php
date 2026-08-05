<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Http\Requests\User;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

final class ValidateGiftCardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['code' => ['required', 'string', 'min:12', 'max:64'], 'currency_code' => ['required', 'string', 'size:3']];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json(['errors' => $validator->errors(), 'message' => __('validation.failed'), 'statusCode' => 422], 422));
    }
}
