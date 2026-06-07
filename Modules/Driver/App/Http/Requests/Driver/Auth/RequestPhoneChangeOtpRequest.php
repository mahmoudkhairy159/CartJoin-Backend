<?php

namespace Modules\Driver\App\Http\Requests\Driver\Auth;

use App\Support\PhoneNormalizer;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class RequestPhoneChangeOtpRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'phone' => [
                'required',
                'string',
                function ($attribute, $value, $fail) {
                    if (PhoneNormalizer::normalizePhone($value) === null) {
                        $fail(__('driver::app.auth.validation.invalid_phone_number'));
                    }
                },
            ],
        ];
    }

    public function authorize(): bool
    {
        return true;
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'errors' => $validator->errors(),
            'message' => __('driver::app.auth.validation.validation_error'),
            'statusCode' => 422,
        ], 422));
    }
}
