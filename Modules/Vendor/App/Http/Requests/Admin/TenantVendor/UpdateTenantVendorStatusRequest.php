<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Requests\Admin\TenantVendor;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Vendor\App\Enums\TenantVendorStatus;

class UpdateTenantVendorStatusRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'status' => ['required', 'integer', Rule::in(TenantVendorStatus::getValues())],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
