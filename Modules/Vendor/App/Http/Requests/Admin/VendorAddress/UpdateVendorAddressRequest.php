<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Requests\Admin\VendorAddress;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Enums\VendorAddressType;

class UpdateVendorAddressRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'vendor_id' => ['required', 'exists:vendors,id'],
            'tenant_id' => [
                'nullable',
                'exists:tenants,id',
                Rule::exists('tenant_vendors', 'tenant_id')
                    ->where(fn ($q) => $q
                        ->where('vendor_id', $this->input('vendor_id'))
                        ->where('status', TenantVendorStatus::APPROVED->value)),
            ],
            'type' => ['nullable', 'integer', Rule::in(VendorAddressType::getValues())],
            'country_id' => ['nullable', 'integer'],
            'state_id' => ['nullable', 'integer'],
            'city_id' => ['nullable', 'integer'],
            'line1' => ['nullable', 'string', 'max:500'],
            'line2' => ['nullable', 'string', 'max:500'],
            'postal_code' => ['nullable', 'string', 'max:50'],
            'phone' => ['nullable', 'string', 'max:50'],
        ];
    }
}
