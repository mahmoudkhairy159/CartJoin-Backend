<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Http\Requests\Tenant\TenantAdmin;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\TenantAdmin\App\Enums\Gender;

class StoreTenantAdminProfileRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'admin_id' => ['required', 'exists:tenant_admins,id'],
            'preferred_locale' => ['nullable', 'string', 'max:10'],
            'bio' => ['nullable', 'string', 'max:1000'],
            'preferences' => ['nullable', 'array'],
            'additional_information' => ['nullable', 'array'],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'gender' => ['nullable', 'integer', Rule::enum(Gender::class)],
            'nationality' => ['nullable', 'string', 'max:100'],
            'national_id' => ['nullable', 'string', 'max:50'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'admin_id.required' => 'Admin ID is required',
            'admin_id.exists' => 'The specified admin does not exist',
            'preferred_locale.string' => 'Preferred locale must be a string',
            'preferred_locale.max' => 'Preferred locale cannot exceed 10 characters',
            'bio.string' => 'Bio must be a string',
            'bio.max' => 'Bio cannot exceed 1000 characters',
            'preferences.array' => 'Preferences must be an array',
            'additional_information.array' => 'Additional information must be an array',
            'date_of_birth.date' => 'Date of birth must be a valid date',
            'date_of_birth.before' => 'Date of birth must be before today',
            'gender.integer' => 'Gender must be a valid integer value',
            'nationality.string' => 'Nationality must be a string',
            'nationality.max' => 'Nationality cannot exceed 100 characters',
            'national_id.string' => 'National ID must be a string',
            'national_id.max' => 'National ID cannot exceed 50 characters',
        ];
    }
}
