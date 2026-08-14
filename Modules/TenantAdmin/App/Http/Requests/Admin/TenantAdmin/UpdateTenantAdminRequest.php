<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Http\Requests\Admin\TenantAdmin;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Core\App\Enums\WeekDay;

class UpdateTenantAdminRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $id = $this->route('id');
        // TENANCY-001 / DATA-001: Platform Admin is cross-tenant by design, so
        // tenant_id is trusted from the body here, but role_id and uniqueness
        // must be correlated to it.
        $tenantId = $this->input('tenant_id');

        $rules = [
            'tenant_id' => ['required', 'exists:tenants,id'],
            // TENANCY-001: role_id must belong to the same tenant_id being
            // persisted — prevents assigning a foreign tenant's role.
            'role_id' => ['required', Rule::exists('tenant_roles', 'id')->where('tenant_id', $tenantId)],
            'name' => ['required', 'string', 'min:3', 'max:256'],
            // DATA-001: username validation restored and, like email/phone,
            // scoped to the composite (tenant_id, column) uniqueness the DB
            // actually enforces, ignoring the current row on update.
            'username' => ['nullable', 'string', 'min:3', 'max:256', Rule::unique('tenant_admins', 'username')->where('tenant_id', $tenantId)->ignore($id)],
            'email' => ['required', 'email', 'max:255', Rule::unique('tenant_admins', 'email')->where('tenant_id', $tenantId)->ignore($id)],
            'phone' => [
                'required',
                'regex:/^\+\d{10,15}$/',
                Rule::unique('tenant_admins', 'phone')->where('tenant_id', $tenantId)->ignore($id),
            ],
            'password' => [
                'nullable',
                'string',
                'min:8',
                'confirmed',
                'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[\W_]).+$/',
            ],
            'image' => ['sometimes', 'image', 'mimes:jpeg,png,jpg,svg', 'max:15000'],
            'is_active' => ['nullable', 'in:0,1'],
            'blocked' => ['nullable', 'in:0,1'],
            'birth_date' => ['nullable', 'date', 'before:today'],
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
            // 'working_days' => ['nullable', 'array'],
            // 'working_days.*.day' => ['required_with:working_days', 'integer', 'in:' . implode(',', array_column(WeekDay::cases(), 'value'))],
            // 'working_days.*.is_open' => ['required_with:working_days', 'in:0,1'],
            // 'working_days.*.slots' => ['array', 'required_if:working_days.*.is_open,true'],
            // 'working_days.*.slots.*.from' => ['required_with:working_days.*.slots', 'date_format:H:i'],
            // 'working_days.*.slots.*.to' => ['required_with:working_days.*.slots', 'date_format:H:i', 'after:working_days.*.slots.*.from'],
        ];

        return $rules;
    }
}
