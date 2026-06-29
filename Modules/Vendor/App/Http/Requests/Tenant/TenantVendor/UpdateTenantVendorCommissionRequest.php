<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Requests\Tenant\TenantVendor;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateTenantVendorCommissionRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'commission_percentage' => ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
        ];
    }
}
