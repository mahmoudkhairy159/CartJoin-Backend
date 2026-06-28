<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Requests\Vendor;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class VendorForgotPasswordResentCodeRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'email' => ['required', 'email', 'exists:vendor_admins,email'],
        ];
    }
}
