<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Requests\Tenant\TenantBranch;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Tenant\App\Http\Requests\Concerns\ValidatesBranchAddress;
use Modules\Tenant\App\Models\TenantBranch;

class UpdateTenantBranchRequest extends BaseFormRequest
{
    use ValidatesBranchAddress;

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $supportedLocales = core()->getSupportedLanguagesKeys();
        $rules = [];

        // REQ-027-004: route {id} is resolved via $this->route('id') — never
        // request('id'), which only reads body/query and is null on a PUT path
        // segment, causing findOrFail() to throw an unhandled exception on
        // every branch update. Mirrors Admin/Tenant/UpdateTenantRequest.
        //
        // Scoped to the acting tenant from canonical request context: an
        // unscoped findOrFail() here would fetch
        // a foreign-tenant branch and run the uniqueness check against that
        // tenant's data, so a validation failure (422) could leak that a
        // cross-tenant branch exists before the controller's own 404 check
        // ever runs — a tenant-isolation enumeration gap.
        $branchId = $this->route('id');
        $tenantId = (int) app(TenantContextInterface::class)->id();
        $tenantBranch = TenantBranch::where('tenant_id', $tenantId)->findOrFail($branchId);

        foreach ($supportedLocales as $locale) {
            $rules[$locale.'.name'] = [
                'required',
                'string',
                'max:255',
                function ($attribute, $value, $fail) use ($locale, $tenantId, $branchId) {
                    $exists = DB::table('tenant_branch_translations as tbt')
                        ->join('tenant_branches as tb', 'tb.id', '=', 'tbt.tenant_branch_id')
                        ->where('tbt.name', $value)
                        ->where('tbt.locale', $locale)
                        ->where('tb.tenant_id', $tenantId)
                        ->where('tbt.tenant_branch_id', '!=', $branchId)
                        ->exists();

                    if ($exists) {
                        $fail(__('tenant::app.admin.tenant_branches.validation.name-already-exists', ['name' => $value]));
                    }
                },
            ];
        }

        $rules = array_merge($rules, $this->branchAddressRules());
        $rules['phone'] = ['nullable', 'regex:/^\+\d{10,15}$/', 'max:255'];
        $rules['email'] = ['nullable', 'email', 'max:255'];

        return $rules;
    }
}
