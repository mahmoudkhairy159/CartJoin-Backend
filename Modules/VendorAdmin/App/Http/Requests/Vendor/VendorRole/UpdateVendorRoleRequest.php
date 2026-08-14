<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Http\Requests\Vendor\VendorRole;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\VendorAdmin\App\Support\VendorAclPermissionKeys;

class UpdateVendorRoleRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'permission_type' => ['required', 'in:all,custom'],
            'permissions' => ['array', 'required_if:permission_type,custom'],
            'permissions.*' => ['string', Rule::in(VendorAclPermissionKeys::all())],
        ];
    }
}
