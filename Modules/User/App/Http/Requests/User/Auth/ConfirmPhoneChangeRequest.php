<?php

namespace Modules\User\App\Http\Requests\User\Auth;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class ConfirmPhoneChangeRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'code' => ['required', 'alpha_num'],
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
