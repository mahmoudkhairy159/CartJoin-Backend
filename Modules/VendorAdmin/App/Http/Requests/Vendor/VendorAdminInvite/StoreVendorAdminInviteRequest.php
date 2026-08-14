<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\Http\Requests\Vendor\VendorAdminInvite;

use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class StoreVendorAdminInviteRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $vendorId = Auth::guard('vendor-api')->user()?->vendor_id;

        return [
            'email' => ['required', 'email', 'max:255'],
            // Role must belong to the acting vendor, same as direct staff creation.
            'role_id' => ['nullable', Rule::exists('vendor_roles', 'id')->where('vendor_id', $vendorId)],
        ];
    }
}
