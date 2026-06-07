<?php

namespace Modules\Admin\App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;

class AdminLoginRequest extends FormRequest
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
                    $exists = DB::table('admins')
                        ->where('email', $value)
                        ->orWhere('username', $value)
                        ->exists();

                    if (!$exists) {
                        $fail('The selected username/email is invalid.');
                    }
                }
            ],
            'password' => ['required']
        ];
    }

    /**
     * Get custom attribute names for validation messages
     */
    public function attributes(): array
    {
        return [
            'identity' => 'username/email',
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
     * @param  \Illuminate\Contracts\Validation\Validator  $validator
     * @return void
     *
     * @throws \Illuminate\Http\Exceptions\HttpResponseException
     */
    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response()->json([
            'errors' => $validator->errors(),
            'message' => __('admin::app.auth.login.validation_error'),
            'statusCode' => 422
        ], 422));
    }
}
