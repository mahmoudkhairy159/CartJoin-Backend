<?php

namespace Modules\User\App\Http\Requests\User\Auth;

use App\Support\PhoneNormalizer;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class ResetPasswordRequest extends FormRequest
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
                    $identity = trim((string) $value);

                    if (filter_var($identity, FILTER_VALIDATE_EMAIL)) {
                        return;
                    }

                    $normalized = PhoneNormalizer::normalizePhone($identity);
                    if ($normalized === null) {
                        $fail('The provided phone number is invalid.');
                    }
                },
            ],
            'password' => ['required', 'confirmed', 'min:6'],
            'code' => ['required', 'alpha_num'],
        ];
    }

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('identity')) {
            return;
        }

        if ($this->has('phone')) {
            $this->merge(['identity' => $this->input('phone')]);
        }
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
            'message' => 'Validation Error',
            'statusCode' => 422,
        ], 422));
    }
}
