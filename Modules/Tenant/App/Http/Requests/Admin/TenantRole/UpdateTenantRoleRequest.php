<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Requests\Admin\TenantRole;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use Modules\Tenant\App\Models\TenantRole;

class UpdateTenantRoleRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $supportedLocales = core()->getSupportedLanguagesKeys();
        $rules = [];

        foreach ($supportedLocales as $locale) {
            $rules[$locale . '.name'] = [
                'required',
                'string',
                'max:255',
                Rule::unique('tenant_role_translations', 'name')
                    ->where('locale', $locale)
                    ->ignore($this->route('id'), 'tenant_role_id')
            ];
            $rules[$locale . '.description'] = [
                'nullable',
                'string',
                'max:5000',
                'min:3',
            ];
        }

        $rules['permission_type'] = ['required', 'in:' . TenantRole::PERMISSION_TYPE_ALL . ',' . TenantRole::PERMISSION_TYPE_CUSTOM];
        $rules['permissions'] = ['array', 'required_if:permission_type,' . TenantRole::PERMISSION_TYPE_CUSTOM];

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
            'message' => 'Validation Error',
            'statusCode'=>422
        ], 422));
    }
}
