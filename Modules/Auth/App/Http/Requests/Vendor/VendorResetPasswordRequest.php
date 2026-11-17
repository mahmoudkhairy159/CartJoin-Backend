<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Requests\Vendor;

use Modules\Auth\App\Traits\AcceptsPhoneRecoveryIdentity;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class VendorResetPasswordRequest extends BaseFormRequest
{
    use AcceptsPhoneRecoveryIdentity;

    public function rules(): array
    {
        return [
            // SEC-005 — no `exists:` rule; see VendorForgotPasswordRequest.
            'email' => ['required', 'string'],
            'password' => [
                'required',
                'confirmed',
                'string',
                'min:8',
                'max:256',
                'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[\W_]).+$/',
            ],
            'code' => ['required', 'alpha_num'],
        ];
    }
}
