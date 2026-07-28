<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Http\Requests\Admin\TenantRole;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\TenantAdmin\App\Models\TenantRole;

class StoreTenantRoleRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $supportedLocales = core()->getSupportedLanguagesKeys();
        $rules = [];

        foreach ($supportedLocales as $locale) {
            $rules[$locale.'.name'] = [
                'required',
                'string',
                'max:255',
                Rule::unique('tenant_role_translations', 'name')
                    ->where('locale', $locale),
            ];
            $rules[$locale.'.description'] = [
                'nullable',
                'string',
                'max:5000',
                'min:3',
            ];
        }

        $rules['permission_type'] = ['required', 'in:'.TenantRole::PERMISSION_TYPE_ALL.','.TenantRole::PERMISSION_TYPE_CUSTOM];
        $rules['permissions'] = ['array', 'required_if:permission_type,'.TenantRole::PERMISSION_TYPE_CUSTOM];
        // REQ-028-001: roles are now tenant-scoped. Platform Admin assigns the
        // owning tenant explicitly (cross-tenant surface by design) — the field
        // is required so no role can ever be left without an owner again.
        $rules['tenant_id'] = ['required', 'integer', 'exists:tenants,id'];

        return $rules;
    }
}
