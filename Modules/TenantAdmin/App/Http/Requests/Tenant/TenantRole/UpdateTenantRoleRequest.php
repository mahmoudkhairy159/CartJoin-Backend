<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Http\Requests\Tenant\TenantRole;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\TenantAdmin\App\Rules\ValidTenantPermissionKeysRule;

/**
 * GAP-001: lets a Tenant Owner/Admin update a role scoped to their own
 * tenant. `tenant_id` is intentionally absent — ownership is enforced by the
 * controller/Service (requireTenantOwnership), never reassignable from the
 * body (Constitution Principle I).
 */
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

        $rules['permission_type'] = ['required', 'in:all,custom'];
        $rules['permissions'] = ['array', 'required_if:permission_type,custom', new ValidTenantPermissionKeysRule];

        return $rules;
    }
}
