<?php
namespace Modules\Tenant\App\Http\Requests\Tenant\TenantBranch;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\Tenant\App\Models\TenantBranch;

class UpdateTenantBranchRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $supportedLocales = core()->getSupportedLanguagesKeys();
        $rules = [];

        $tenantBranch = TenantBranch::findOrFail(request('id'));
        $tenantId = $tenantBranch->tenant_id;
        $branchId = request('id');

        foreach ($supportedLocales as $locale) {
            $rules[$locale . '.name'] = [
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
                }
            ];
        }

        $rules['tenant_id'] = ['required', 'exists:tenants,id'];
        $rules['address'] = ['required', 'string', 'max:5000'];
        $rules['latitude'] = ['required', 'numeric', 'between:-90,90'];
        $rules['longitude'] = ['required', 'numeric', 'between:-180,180'];
        $rules['phone'] = ['nullable', 'regex:/^\+\d{10,15}$/', 'max:255'];
        $rules['email'] = ['nullable', 'email', 'max:255'];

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
            'statusCode' => 422
        ], 422));
    }
}
