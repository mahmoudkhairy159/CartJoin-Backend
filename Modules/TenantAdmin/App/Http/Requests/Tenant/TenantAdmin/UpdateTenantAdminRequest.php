<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Http\Requests\Tenant\TenantAdmin;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateTenantAdminRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $id = $this->route('id');

        return [
            // tenant_id intentionally NOT accepted from the body (Principle I).
            // role_id is validated against the authenticated tenant's roles only,
            // so a tenant admin cannot assign a role from another tenant.
            'role_id' => ['nullable', 'integer', Rule::exists('tenant_roles', 'id')->where('tenant_id', $this->resolvedTenantId())],
            'name' => ['required', 'string', 'min:3', 'max:256'],
            'username' => ['nullable', 'string', 'min:3', 'max:256', 'unique:tenant_admins,username,'.$id],
            'email' => ['required', 'email', 'max:255', 'unique:tenant_admins,email,'.$id],
            'phone' => ['required', 'string', 'max:255', 'unique:tenant_admins,phone,'.$id],
            'password' => ['nullable', 'string', 'min:8', 'confirmed', 'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[\W_]).+$/'],
            'image' => ['sometimes', 'image', 'mimes:jpeg,png,jpg,svg', 'max:15000'],
            'is_active' => ['nullable', 'in:0,1'],
            'blocked' => ['nullable', 'in:0,1'],
            'address' => ['nullable', 'array'],
            'address.type' => ['nullable', 'integer', 'in:1,2,3,4'],
            'address.label' => ['nullable', 'string', 'max:255'],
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
     * Resolve the tenant_id from the authenticated tenant admin, never the body.
     */
    private function resolvedTenantId(): ?int
    {
        return auth('tenant-api')->user()?->tenant_id;
    }
}
