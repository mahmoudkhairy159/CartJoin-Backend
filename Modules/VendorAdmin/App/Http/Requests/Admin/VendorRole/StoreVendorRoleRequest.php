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
     *
     * Since `specs/031-vendor-admin-audit` (REQ-031-002), `vendor_id` is
     * required (Platform Admin creates a role for a specific vendor — the
     * Admin surface legitimately manages cross-vendor roles, so vendor_id is
     * accepted from the body here, unlike the vendor portal).
     */
    public function rules(): array
    {
        return [
            'vendor_id' => ['required', 'integer', 'exists:vendors,id'],
            'permission_type' => ['required', 'in:'.VendorRole::PERMISSION_TYPE_ALL.','.VendorRole::PERMISSION_TYPE_CUSTOM],
            'permissions' => ['array', 'required_if:permission_type,'.VendorRole::PERMISSION_TYPE_CUSTOM],
            'permissions.*' => ['string'],
        ];
    }
}
