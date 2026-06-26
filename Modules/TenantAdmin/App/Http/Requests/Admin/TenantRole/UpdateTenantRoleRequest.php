<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Http\Requests\Admin\TenantRole;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\TenantAdmin\App\Models\TenantRole;

class UpdateTenantRoleRequest extends BaseFormRequest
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
                    ->where('locale', $locale)
                    ->ignore($this->route('id'), 'tenant_role_id'),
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

        return $rules;
    }
}
