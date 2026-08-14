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
            'admin_id.required' => __('tenantadmin::app.validation.tenant_admin_profile.admin_id.required'),
            'admin_id.exists' => __('tenantadmin::app.validation.tenant_admin_profile.admin_id.exists'),
            'preferred_locale.string' => __('tenantadmin::app.validation.tenant_admin_profile.preferred_locale.string'),
            'preferred_locale.max' => __('tenantadmin::app.validation.tenant_admin_profile.preferred_locale.max'),
            'bio.string' => __('tenantadmin::app.validation.tenant_admin_profile.bio.string'),
            'bio.max' => __('tenantadmin::app.validation.tenant_admin_profile.bio.max'),
            'preferences.array' => __('tenantadmin::app.validation.tenant_admin_profile.preferences.array'),
            'additional_information.array' => __('tenantadmin::app.validation.tenant_admin_profile.additional_information.array'),
            'date_of_birth.date' => __('tenantadmin::app.validation.tenant_admin_profile.date_of_birth.date'),
            'date_of_birth.before' => __('tenantadmin::app.validation.tenant_admin_profile.date_of_birth.before'),
            'gender.integer' => __('tenantadmin::app.validation.tenant_admin_profile.gender.integer'),
            'gender.enum' => __('tenantadmin::app.validation.tenant_admin_profile.gender.enum'),
            'nationality.string' => __('tenantadmin::app.validation.tenant_admin_profile.nationality.string'),
            'nationality.max' => __('tenantadmin::app.validation.tenant_admin_profile.nationality.max'),
            'national_id.string' => __('tenantadmin::app.validation.tenant_admin_profile.national_id.string'),
            'national_id.max' => __('tenantadmin::app.validation.tenant_admin_profile.national_id.max'),
        ];
    }
}
