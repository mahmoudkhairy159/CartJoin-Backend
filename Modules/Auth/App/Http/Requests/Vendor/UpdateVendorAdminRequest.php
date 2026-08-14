<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Requests\Vendor;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateVendorAdminRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:256'],
            'email' => ['required', 'email', 'max:255', 'unique:vendor_admins,email,'.auth('vendor-api')->id()],
            // SEC-007 — no password field: credential changes go exclusively
            // through the dedicated change-password endpoint, which proves
            // the current password before writing a new one.
        ];
    }
}
