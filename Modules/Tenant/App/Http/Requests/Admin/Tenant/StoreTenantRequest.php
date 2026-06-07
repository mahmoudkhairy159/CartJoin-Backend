<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Requests\Admin\Tenant;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use Modules\Tenant\App\Enums\TenantTypeEnum;

class StoreTenantRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $supportedLocales = core()->getSupportedLanguagesKeys();
        $rules = [];

        foreach ($supportedLocales as $locale) {
            $rules[$locale.'.name'] = $this->localizedNameRules();
        }

        $rules = array_merge($rules, [
            'code' => ['nullable', 'string', 'max:255', 'unique:tenants,code'],
            'type' => ['required', 'integer', Rule::in(TenantTypeEnum::getValues())],
            'status' => ['required', 'in:0,1'],
            'email' => ['nullable', 'email', 'max:255', 'unique:tenants,email'],
            'phone' => [
                'required',
                'regex:/^\+\d{10,15}$/',
                'unique:tenants,phone',
            ],
            'image' => ['sometimes', 'image', 'mimes:jpeg,png,jpg,svg', 'max:15000'],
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

    private function localizedNameRules(): array
    {
        return ['required', 'string', 'max:255'];
    }

    /**
     * Handle a failed validation attempt.
     *
     * @param  \Illuminate\Contracts\Validation\Validator  $validator
     * @return void
     *
     * @throws \Illuminate\Http\Exceptions\HttpResponseException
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
