<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Requests\Tenant\TenantOwner;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateTenantOwnerRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'owners' => ['required', 'array'],
            'owners.*.id' => ['nullable', 'integer', 'exists:tenant_owners,id'],
            'owners.*.tenant_id' => ['required', 'exists:tenants,id'],
            'owners.*.name' => ['required', 'string', 'max:255'],
            'owners.*.title' => ['nullable', 'string', 'max:255'],
            'owners.*.phone' => ['nullable', 'string', 'max:255'],
            'owners.*.email' => ['nullable', 'email', 'max:255'],
            'owners.*.status' => ['nullable', 'in:0,1'],
            'owners.*.image' => ['nullable', 'image', 'mimes:jpeg,png,jpg,svg', 'max:15000'],
            'deleted_owners' => ['nullable', 'array'],
            'deleted_owners.*' => ['nullable', 'integer', 'exists:tenant_owners,id'],
        ];
    }
}
