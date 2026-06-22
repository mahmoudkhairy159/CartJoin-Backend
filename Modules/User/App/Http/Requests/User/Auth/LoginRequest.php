<?php

namespace Modules\User\App\Http\Requests\User\Auth;

use App\Support\PhoneNormalizer;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class LoginRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'identity' => [
                'required',
                'string',
                function ($attribute, $value, $fail) {
                    $phoneLoginEnabled = (bool) config('user_auth.user.phone_login_enabled', true);
                    $dualLoginEnabled = (bool) config('user_auth.user.dual_login_enabled', true);
                    $normalizedPhone = PhoneNormalizer::normalizePhone($value);

                    if ($phoneLoginEnabled && ! $dualLoginEnabled && $normalizedPhone === null) {
                        $fail(__('user::app.auth.validation.invalid_credentials'));
                    }
                },
            ],
            'password' => ['required'],
        ];
    }

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Handle a failed validation attempt.
     *
     * @return void
     *
     * @throws \Illuminate\Http\Exceptions\HttpResponseException
     */
    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response()->json([
            'errors' => $validator->errors(),
            'message' => __('user::app.auth.validation.validation_error'),
            'statusCode' => 422,
        ], 422));
    }
}
