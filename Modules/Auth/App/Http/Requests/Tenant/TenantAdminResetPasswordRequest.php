<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Requests\Tenant;

use Modules\Auth\App\Traits\AcceptsPhoneRecoveryIdentity;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class TenantAdminResetPasswordRequest extends BaseFormRequest
{
    use AcceptsPhoneRecoveryIdentity;

    public function rules(): array
    {
        return [
            // SEC-005 — no `exists:` rule; see ForgotPasswordRequest.
            'email' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[\W_]).+$/'],
            'code' => ['required', 'string', 'alpha_num', 'max:10'],
        ];
    }
}
