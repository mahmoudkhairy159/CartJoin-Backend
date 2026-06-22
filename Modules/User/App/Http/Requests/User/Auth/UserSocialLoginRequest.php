<?php

namespace Modules\User\App\Http\Requests\User\Auth;

use App\Support\PhoneNormalizer;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class UserSocialLoginRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'provider' => ['required', 'in:facebook,google,apple'],
            'provider_token' => ['required', 'string'],
            'phone' => [
                'nullable',
                'string',
                function ($attribute, $value, $fail) {
                    if ($value && PhoneNormalizer::normalizePhone($value) === null) {
                        $fail('The provided phone number is invalid.');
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
            'message' => __('user::app.auth.validation.validation_error'),
            'statusCode' => 422,
        ], 422));
    }
}
