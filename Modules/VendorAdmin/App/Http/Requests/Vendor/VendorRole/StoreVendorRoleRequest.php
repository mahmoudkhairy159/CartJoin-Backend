<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Http\Requests\Vendor\VendorRole;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\VendorAdmin\App\Support\VendorAclPermissionKeys;

/**
 * GAP-002: vendor-portal role creation. vendor_id is intentionally NOT
 * accepted from the body — the controller derives it from the authenticated
 * vendor admin. `permissions.*` is restricted to the vendor ACL catalog so a
 * caller cannot invent an unknown permission key.
 */
class StoreVendorRoleRequest extends BaseFormRequest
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
