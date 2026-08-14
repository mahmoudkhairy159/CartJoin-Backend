<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Requests\Tenant;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class TenantAdminVerifyResetPasswordRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'alpha_num', 'max:10'],
            // SEC-005 — no `exists:` rule; see ForgotPasswordRequest.
            'email' => ['required', 'email', 'max:255'],
        ];
    }
}
