<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Requests\Admin\TenantBranch;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Tenant\App\Http\Requests\Concerns\ValidatesBranchAddress;

class StoreTenantBranchRequest extends BaseFormRequest
{
    use ValidatesBranchAddress;

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $supportedLocales = core()->getSupportedLanguagesKeys();
        $rules = [];

        $tenantId = request('tenant_id');

        foreach ($supportedLocales as $locale) {
            $rules[$locale.'.name'] = [
                'required',
                'string',
                'max:255',
                function ($attribute, $value, $fail) use ($locale, $tenantId) {
                    $exists = DB::table('tenant_branch_translations as tbt')
                        ->join('tenant_branches as tb', 'tb.id', '=', 'tbt.tenant_branch_id')
                        ->where('tbt.name', $value)
                        ->where('tbt.locale', $locale)
                        ->where('tb.tenant_id', $tenantId)
                        ->exists();

                    if ($exists) {
                        $fail(__('tenant::app.admin.tenant_branches.validation.name-already-exists', ['name' => $value]));
                    }
                },
            ];
        }

        $rules['tenant_id'] = ['required', Rule::exists('tenants', 'id')->where('is_active', 1)];
        $rules = array_merge($rules, $this->branchAddressRules());
        $rules['phone'] = ['nullable',   'regex:/^\+\d{10,15}$/', 'max:255'];
        $rules['email'] = ['nullable', 'email', 'max:255'];

        return $rules;
    }
}
