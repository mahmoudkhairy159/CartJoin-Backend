<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Http\Requests\Admin\VendorAdmin;

use Illuminate\Validation\Rule;
use Modules\Auth\App\Traits\NormalizesPhoneIdentity;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\VendorAdmin\App\Enums\Gender;
use Modules\VendorAdmin\App\Support\VendorAdminPasswordRules;

class StoreVendorAdminRequest extends BaseFormRequest
{
    use NormalizesPhoneIdentity;

    /**
     * Validation rules for creating a vendor admin.
     *
     * vendor_admins columns: vendor_id, role_id, name, email, password,
     * is_active, is_owner. No username/birth_date/blocked columns exist.
     */
    public function rules(): array
    {
        return [
            'vendor_id' => ['required', Rule::exists('vendors', 'id')->where('is_active', 1)],
            // TENANCY-002: role must belong to the same vendor as the staff row.
            'role_id' => ['nullable', Rule::exists('vendor_roles', 'id')->where('vendor_id', $this->input('vendor_id'))],
            'name' => ['required', 'string', 'min:3', 'max:255'],
            'phone' => ['required', 'string', 'regex:/^\+?\d{10,14}$/', Rule::unique('vendor_admins', 'phone')],
            'email' => ['nullable', 'email', 'max:255', 'unique:vendor_admins,email'],
            'password' => VendorAdminPasswordRules::rules(required: true, confirmed: true),
            'is_active' => ['nullable', 'in:0,1'],
            'is_owner' => ['nullable', 'in:0,1'],
            'profile' => ['nullable', 'array'],
            'profile.preferred_locale' => ['nullable', 'string', 'max:10'],
            'profile.bio' => ['nullable', 'string', 'max:1000'],
            'profile.preferences' => ['nullable', 'array'],
            'profile.additional_information' => ['nullable', 'array'],
            'profile.date_of_birth' => ['nullable', 'date', 'before:today'],
            'profile.gender' => ['nullable', 'integer', Rule::enum(Gender::class)],
            'profile.nationality' => ['nullable', 'string', 'max:100'],
            'profile.national_id' => ['nullable', 'string', 'max:50'],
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
}
