<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Requests\Vendor;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class VendorVerifyResetPasswordRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'code' => ['required', 'alpha_num'],
            'email' => ['required', 'email', 'exists:vendor_admins,email'],
        ];
    }
}
