<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Requests\Vendor;

use Illuminate\Validation\Rule;
use Modules\Auth\App\Traits\NormalizesPhoneIdentity;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateVendorAdminRequest extends BaseFormRequest
{
    use NormalizesPhoneIdentity;

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:256'],
            'phone' => ['required', 'string', 'regex:/^\+?\d{10,14}$/', Rule::unique('vendor_admins', 'phone')->ignore(auth('vendor-api')->id())],
            'email' => ['nullable', 'email', 'max:255', 'unique:vendor_admins,email,'.auth('vendor-api')->id()],
            // SEC-007 — no password field: credential changes go exclusively
            // through the dedicated change-password endpoint, which proves
            // the current password before writing a new one.
        ];
    }
}
