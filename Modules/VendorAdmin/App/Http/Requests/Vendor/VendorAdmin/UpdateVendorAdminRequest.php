<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Http\Requests\Vendor\VendorAdmin;

use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Modules\Auth\App\Traits\NormalizesPhoneIdentity;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\VendorAdmin\App\Enums\Gender;
use Modules\VendorAdmin\App\Support\VendorAdminPasswordRules;

class UpdateVendorAdminRequest extends BaseFormRequest
{
    use NormalizesPhoneIdentity;

    public function rules(): array
    {
        $id = $this->route('id');
        $vendorId = Auth::guard('vendor-api')->user()?->vendor_id;

        return [
            // REQ-031-003: role_id must belong to the acting vendor, so a vendor
            // admin cannot reassign staff to another vendor's role (mirrors 028).
            'role_id' => ['nullable', Rule::exists('vendor_roles', 'id')->where('vendor_id', $vendorId)],
            'name' => ['required', 'string', 'min:3', 'max:255'],
            'phone' => ['required', 'string', 'regex:/^\+?\d{10,14}$/', Rule::unique('vendor_admins', 'phone')->ignore($id)],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('vendor_admins', 'email')->ignore($id)],
            'password' => VendorAdminPasswordRules::rules(required: false, confirmed: true),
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
