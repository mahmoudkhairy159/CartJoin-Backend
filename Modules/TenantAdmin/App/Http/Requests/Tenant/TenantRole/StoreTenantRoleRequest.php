<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Http\Requests\Tenant\TenantRole;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\TenantAdmin\App\Rules\ValidTenantPermissionKeysRule;

/**
 * GAP-001: lets a Tenant Owner/Admin create a role scoped to their own
 * tenant. Unlike the Admin-surface StoreTenantRoleRequest, `tenant_id` is
 * never accepted here — TenantRole::creating() (BelongsToCurrentTenant)
 * stamps it from the resolved tenant context, never the request body
 * (Constitution Principle I). `permissions` is checked against the tenant
 * ACL catalog; the grant-ceiling check (a tenant admin cannot grant a
 * permission it does not hold) runs in TenantRolePrivilegePolicy, which
 * needs the raw payload and therefore cannot be expressed as a validation
 * rule.
 */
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

        $rules['permission_type'] = ['required', 'in:all,custom'];
        $rules['permissions'] = ['array', 'required_if:permission_type,custom', new ValidTenantPermissionKeysRule];

        return $rules;
    }
}
