<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Requests\Admin\TenantVendor;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateTenantVendorStatusRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            // The target status is implied by the dedicated route/action
            // (approve/suspend/reject/pending), never accepted from the body.
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
