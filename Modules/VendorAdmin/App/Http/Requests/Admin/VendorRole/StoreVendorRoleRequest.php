<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Http\Requests\Admin\VendorRole;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\VendorAdmin\App\Models\VendorRole;

class StoreVendorRoleRequest extends BaseFormRequest
{
    /**
     * vendor_roles has no name/description columns — only permission_type and
     * the permissions JSON payload (plus created_by/updated_by audit ints).
     */
    public function rules(): array
    {
        return [
            'permission_type' => ['required', 'in:'.VendorRole::PERMISSION_TYPE_ALL.','.VendorRole::PERMISSION_TYPE_CUSTOM],
            'permissions' => ['array', 'required_if:permission_type,'.VendorRole::PERMISSION_TYPE_CUSTOM],
            'permissions.*' => ['string'],
        ];
    }
}
