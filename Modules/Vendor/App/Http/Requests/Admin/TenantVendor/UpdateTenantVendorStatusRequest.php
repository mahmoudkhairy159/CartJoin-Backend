<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Requests\Admin\TenantVendor;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateTenantVendorStatusRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(['pending', 'approved', 'suspended', 'rejected'])],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
