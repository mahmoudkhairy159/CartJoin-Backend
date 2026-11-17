<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Requests\Tenant;

use Modules\Auth\App\Traits\AcceptsPhoneRecoveryIdentity;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class TenantAdminVerifyResetPasswordRequest extends BaseFormRequest
{
    use AcceptsPhoneRecoveryIdentity;

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'alpha_num', 'max:10'],
            // SEC-005 — no `exists:` rule; see ForgotPasswordRequest.
            'email' => ['required', 'string', 'max:255'],
        ];
    }
}
