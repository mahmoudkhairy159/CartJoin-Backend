<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Requests\Tenant\Tenant;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class UpdateTenantRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $supportedLocales = core()->getSupportedLanguagesKeys();
        $rules = [];

        // Translation fields validation
        foreach ($supportedLocales as $locale) {
            $rules[$locale.'.name'] = [
                'required',
                'string',
                'max:255',
                Rule::unique('tenant_translations', 'name')
                    ->where('locale', $locale)
                    ->ignore($this->id, 'tenant_id'),
            ];
        }

        // Model fields validation based on actual Tenant model
        $rules = array_merge($rules, [
            'email' => ['nullable', 'email', 'max:255', Rule::unique('tenants', 'email')->ignore($this->id)],
            'phone' => [
                'required',
                'regex:/^\+\d{10,15}$/',
                Rule::unique('tenants', 'phone')->ignore($this->id),
            ],
            'image' => ['sometimes', 'image', 'mimes:jpeg,png,jpg,svg,webp', 'max:5048'], // 5MB
        ]);

        return $rules;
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
     */
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'errors' => $validator->errors(),
            'message' => 'Validation Error',
            'statusCode' => 422,
        ], 422));
    }
}
