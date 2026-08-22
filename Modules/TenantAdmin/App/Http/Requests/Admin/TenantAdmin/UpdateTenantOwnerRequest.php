<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Http\Requests\Admin\TenantAdmin;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateTenantOwnerRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            // min:1 — updateOwners replaces the whole set, so an empty array
            // would strip a tenant of every owner and leave it orphaned. An
            // ownerless tenant is not a valid state; reject it here rather than
            // relying on the client to prevent it.
            'owner_ids' => ['required', 'array', 'min:1'],
            // Correlate each id to the tenant in the route, matching
            // StoreTenantAdminRequest's role_id rule. A plain global
            // `exists:tenant_admins,id` accepted another tenant's administrator
            // and then TenantAdminRepository::setOwners() — which filters on
            // tenant_id — silently dropped it, so the caller got a 200 for a
            // request that was only partly applied. Reject it instead.
            'owner_ids.*' => [
                'integer',
                Rule::exists('tenant_admins', 'id')->where('tenant_id', $this->route('id')),
            ],
        ];
    }
}
