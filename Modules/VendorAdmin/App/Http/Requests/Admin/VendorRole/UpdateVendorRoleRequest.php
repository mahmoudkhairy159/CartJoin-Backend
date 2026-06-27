<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Http\Requests\Admin\VendorRole;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\VendorAdmin\App\Models\VendorRole;

class UpdateVendorRoleRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'permission_type' => ['required', 'in:'.VendorRole::PERMISSION_TYPE_ALL.','.VendorRole::PERMISSION_TYPE_CUSTOM],
            'permissions' => ['array', 'required_if:permission_type,'.VendorRole::PERMISSION_TYPE_CUSTOM],
            'permissions.*' => ['string'],
        ];
    }
}
