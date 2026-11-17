<?php

declare(strict_types=1);

namespace Modules\Auth\App\Http\Requests\Admin;

use Modules\Auth\App\Traits\AcceptsPhoneRecoveryIdentity;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class AdminVerifyResetPasswordRequest extends BaseFormRequest
{
    use AcceptsPhoneRecoveryIdentity;

    public function rules(): array
    {
        return [
            'code' => ['required', 'alpha_num'],
            // SEC-005 — no `exists:` rule; see ForgotPasswordRequest.
            'email' => ['required', 'string'],
        ];
    }
}
