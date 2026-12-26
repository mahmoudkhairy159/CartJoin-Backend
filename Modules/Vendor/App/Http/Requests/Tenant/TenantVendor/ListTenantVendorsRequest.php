<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Requests\Tenant\TenantVendor;

use Illuminate\Validation\Rule;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Http\Requests\VendorListRequest;

final class ListTenantVendorsRequest extends VendorListRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            ...$this->idRules('vendorId'),
            'status' => ['nullable', 'integer', Rule::enum(TenantVendorStatus::class)],
        ];
    }
}
