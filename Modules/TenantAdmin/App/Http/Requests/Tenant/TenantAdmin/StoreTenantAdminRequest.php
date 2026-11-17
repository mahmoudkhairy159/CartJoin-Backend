<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Http\Requests\Tenant\TenantAdmin;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Validation\Rule;
use Modules\Auth\App\Traits\NormalizesPhoneIdentity;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class StoreTenantAdminRequest extends BaseFormRequest
{
    use NormalizesPhoneIdentity;

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $tenantId = $this->resolvedTenantId();

        return [
            // tenant_id is intentionally NOT accepted from the body — the
            // controller derives it from the authenticated tenant admin
            // (Constitution Principle I: tenant_id never comes from the request).
            // REQ-028-003: role_id must belong to the acting tenant, so a tenant
            // admin cannot assign another tenant's role to a new staff account.
            'role_id' => ['required', 'integer', Rule::exists('tenant_roles', 'id')->where('tenant_id', $tenantId)],
            'name' => ['required', 'string', 'min:3', 'max:256'],
            // REQ-028-005: uniqueness is per-tenant (matches the DB composite
            // uniques (tenant_id, email/phone/username)), not global — two
            // different tenants may legitimately share an identifier.
            'username' => ['nullable', 'string', 'min:3', 'max:256', Rule::unique('tenant_admins', 'username')->where('tenant_id', $tenantId)],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('tenant_admins', 'email')->where('tenant_id', $tenantId)],
            'phone' => ['required', 'string', 'max:255', Rule::unique('tenant_admins', 'phone')->where('tenant_id', $tenantId)],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[\W_]).+$/'],
            'image' => ['sometimes', 'image', 'mimes:jpeg,png,jpg,svg', 'max:15000'],
            'is_active' => ['nullable', 'in:0,1'],
            'blocked' => ['nullable', 'in:0,1'],
            'address' => ['nullable', 'array'],
            'address.type' => ['nullable', 'integer', 'in:1,2,3,4'],
            'address.phone' => ['nullable', 'string', 'max:255'],
            'address.address' => ['required_with:address', 'string', 'max:5000'],
            'address.latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'address.longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'address.city_id' => ['nullable', 'integer'],
            'address.state_id' => ['nullable', 'integer'],
            'address.country_id' => ['nullable', 'integer'],
            'address.postal_code' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * Resolve the tenant_id from the authenticated tenant admin, never the body
     * (Constitution Principle I).
     */
    private function resolvedTenantId(): ?int
    {
        return app(TenantContextInterface::class)->id();
    }
}
