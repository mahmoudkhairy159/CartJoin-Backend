<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Requests\Tenant\TenantBranch;

use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Tenant\App\Models\TenantBranch;

class UpdateTenantBranchRequest extends BaseFormRequest
{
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
        // Scoped to the acting tenant (merged onto the request by the
        // controller constructor): an unscoped findOrFail() here would fetch
        // a foreign-tenant branch and run the uniqueness check against that
        // tenant's data, so a validation failure (422) could leak that a
        // cross-tenant branch exists before the controller's own 404 check
        // ever runs — a tenant-isolation enumeration gap.
        $branchId = $this->route('id');
        $tenantId = (int) request('tenant_id');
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

        $rules['tenant_id'] = ['required', 'exists:tenants,id'];
        $rules['address'] = ['required', 'array'];
        $rules['address.address'] = ['required', 'string', 'max:5000'];
        $rules['address.latitude'] = ['required', 'numeric', 'between:-90,90'];
        $rules['address.longitude'] = ['required', 'numeric', 'between:-180,180'];
        $rules['phone'] = ['nullable', 'regex:/^\+\d{10,15}$/', 'max:255'];
        $rules['email'] = ['nullable', 'email', 'max:255'];

        return $rules;
    }
}
