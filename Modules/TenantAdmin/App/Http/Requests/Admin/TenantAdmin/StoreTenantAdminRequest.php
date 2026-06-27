<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\Http\Requests\Admin\TenantAdmin;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class StoreTenantAdminRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'tenant_id' => ['required', 'exists:tenants,id'],
            'role_id' => ['required', 'exists:tenant_roles,id'],
            'name' => ['required', 'string', 'min:3', 'max:256'],
            'username' => ['nullable', 'string', 'min:3', 'max:256', 'unique:tenant_admins,username'],
            'email' => ['required', 'email', 'max:255', 'unique:tenant_admins,email'],
            'phone' => [
                'required',
                'regex:/^\+\d{10,15}$/',
                'unique:tenant_admins,phone',
            ],
            'password' => [
                'required',
                'string',
                'min:8',
                'confirmed',
                'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[\W_]).+$/',
            ],
            'birth_date' => ['nullable', 'date', 'before:today'],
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
            // 'working_days' => ['required', 'array'],
            // 'working_days.*.day' => ['required', 'integer', 'in:' . implode(',', array_column(WeekDay::cases(), 'value'))],
            // 'working_days.*.is_open' => ['required', 'in:0,1'],
            // 'working_days.*.slots' => ['array', 'required_if:working_days.*.is_open,true'],
            // 'working_days.*.slots.*.from' => ['required_with:working_days.*.slots', 'date_format:H:i'],
            // 'working_days.*.slots.*.to' => ['required_with:working_days.*.slots', 'date_format:H:i', 'after:working_days.*.slots.*.from'],
        ];
    }
}
